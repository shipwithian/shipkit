<?php

namespace App\Support\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The models whose list a visitor may open, from the `viewAny` of every policy in `app/Policies`.
 * The sidebar shows a feature's item by it, so a new feature needs no shared list to edit.
 */
final readonly class ViewableModels
{
    /**
     * @return list<string> model names without their namespace, such as `User`
     */
    public function for(?User $user): array
    {
        return array_values(array_filter(
            self::names(),
            fn (string $model): bool => Gate::forUser($user)->allows('viewAny', "App\\Models\\{$model}"),
        ));
    }

    /**
     * Every model with a policy that says who may open its list.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        $models = array_map(
            fn (string $file): string => basename($file, 'Policy.php'),
            glob(app_path('Policies/*Policy.php')) ?: [],
        );

        return array_values(array_filter($models, fn (string $model): bool => class_exists("App\\Models\\{$model}")
            && method_exists("App\\Policies\\{$model}Policy", 'viewAny')));
    }
}
