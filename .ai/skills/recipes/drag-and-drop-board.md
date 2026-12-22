# Drag-and-drop board

Columns of cards that people move by mouse, finger, or keyboard. Each drop shows at once and saves; a failed save puts the card back. For a single sortable list, use the same parts with one column.

The parts come from dnd kit: `@dnd-kit/core` for dragging, `@dnd-kit/sortable` for order, and `@dnd-kit/utilities` for the moving style. A board that only shows columns needs none of them: a status select on each card is enough.

## Save the order on the server

Keep an integer `position` per card. One Action locks the parent, moves the card, and renumbers, so two people dragging at once cannot leave a gap or a tie:

```php
public function handle(User $actor, Task $task, int $position, Channel $channel): void
{
    DB::transaction(function () use ($task, $position): void {
        $project = Project::query()->whereKey($task->project_id)->lockForUpdate()->firstOrFail();
        $tasks = $project->tasks()->orderBy('position')->get();
        $moving = $tasks->findOrFail($task->id);

        $reordered = $tasks->except([$moving->id])->values();
        $reordered->splice($position - 1, 0, [$moving]);

        foreach ($reordered->values() as $index => $current) {
            $current->update(['position' => $index + 1]);
        }
    });
}
```

When a drop changes the column and the place, send both in one request to one Action. The app this came from sent two, and a failure between them left the card in the right column at the wrong place.

## Set up the board

```tsx
const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
    useSensor(KeyboardSensor, {
        coordinateGetter: boardKeyboardCoordinates(columnOrder),
        // Smooth scrolling would let the next arrow key measure cards halfway through the scroll.
        scrollBehavior: 'auto',
    }),
);
```

- `DndContext` takes the sensors, `collisionDetection={closestCorners}`, the four drag handlers, and `accessibility={{ announcements }}`.
- Each column is a `SortableContext` with `verticalListSortingStrategy`, and also a drop target of its own, through `useSortable` or `useDroppable`, or an empty column accepts nothing.
- Each card calls `useSortable({ id, disabled: saving })`. Give `listeners` and `attributes` to a grip `Button` with a label such as "Move Invoice page", not to the whole card, so its other buttons work and a phone can still scroll. The grip has `touch-none`.
- Render the card being dragged again inside `DragOverlay`, or a scrolling column cuts it off.
- The announcements name things as the page does ("Invoice page dropped in Done."); the default ones read ids aloud.

## The trap: arrow keys

The default keyboard getter can land a card back in its own column, because a dragged card sits a fraction of a pixel to the left of it. This one steps to the next column in the order shown:

```ts
import type { KeyboardCoordinateGetter } from '@dnd-kit/core';
import { sortableKeyboardCoordinates } from '@dnd-kit/sortable';

/**
 * Moves a card or column picked up with the keyboard: left and right step to the next column in
 * the order the board shows them; up and down move within a column, or between stacked columns.
 * The default sortable getter can land back in the card's own column, because the dragged card
 * sits a fraction of a pixel left of it.
 *
 * @param order the columns in the order the board shows them
 */
export function boardKeyboardCoordinates(
    order: string[],
): KeyboardCoordinateGetter {
    return (event, args) => {
        const step = { ArrowLeft: -1, ArrowRight: 1 }[event.code];
        const { collisionRect, droppableRects } = args.context;

        if (step === undefined || !collisionRect) {
            return sortableKeyboardCoordinates(event, args);
        }

        event.preventDefault();

        const centre = {
            x: collisionRect.left + collisionRect.width / 2,
            y: collisionRect.top + collisionRect.height / 2,
        };
        const current = order.findIndex((column) => {
            const rect = droppableRects.get(column);

            return (
                rect !== undefined &&
                centre.x >= rect.left &&
                centre.x <= rect.right &&
                centre.y >= rect.top &&
                centre.y <= rect.bottom
            );
        });
        const target = droppableRects.get(order[current + step] ?? '');

        return current >= 0 && target
            ? { x: target.left, y: target.top }
            : undefined;
    };
}
```

## Keep the cards in state

Hold `Record<column, card[]>` in a hook of its own:

1. **Start:** remember the columns as they are.
2. **Over another column:** move the card between the arrays, so a gap opens where it would land.
3. **End:** reorder within the column with `arrayMove`, show it, and save only when the column or place changed. `preserveState` and `preserveScroll` keep the page still.
4. **Cancel, or a failed save:** put back what step 1 remembered, and say so in a toast. Handle a lost connection as well as a validation error.
5. **New props from the server** replace the state only while nothing is being dragged or saved, or a reload drops the card out of someone's hand.

## Prove

- In a browser: focus a grip, press Space, ArrowRight, Space, and the card is in the next column, also after a reload.
- Escape puts the card back, and so does a refused save.
- A card can be dropped into an empty column.
- Every position is 1 to n without gaps after moving to the top, the bottom, and past the end.
- Someone who may not edit gets no grip, and a 403 from the route.
