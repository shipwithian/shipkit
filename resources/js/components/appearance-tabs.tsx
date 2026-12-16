import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { Button } from '@/components/ui/button';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

type AppearanceToggleTabProps = HTMLAttributes<HTMLDivElement> & {
    compact?: boolean;
};

export function AppearanceToggleTab({
    compact = false,
    className = '',
    ...props
}: AppearanceToggleTabProps) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: { value: Appearance; icon: LucideIcon; label: string }[] = [
        { value: 'light', icon: Sun, label: 'Light' },
        { value: 'dark', icon: Moon, label: 'Dark' },
        { value: 'system', icon: Monitor, label: 'System' },
    ];

    return (
        <div
            role="group"
            aria-label="Theme"
            className={cn(
                'bg-muted gap-1 rounded-lg p-1',
                compact ? 'grid w-full grid-cols-3' : 'inline-flex',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <Button
                    key={value}
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-pressed={appearance === value}
                    title={compact ? label : undefined}
                    onClick={(event) => updateAppearance(value, event)}
                    className={cn(
                        'h-auto rounded-md font-normal transition-colors',
                        compact ? 'px-2 py-1.5' : 'gap-0 px-3.5 py-1.5 text-sm',
                        appearance === value
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                    )}
                >
                    <Icon
                        aria-hidden="true"
                        className={compact ? 'size-4' : '-ml-1 h-4 w-4'}
                    />
                    <span className={compact ? 'sr-only' : 'ml-1.5'}>
                        {label}
                    </span>
                </Button>
            ))}
        </div>
    );
}
