<?php

use App\Support\Architecture\ProjectLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Testing\TestCase;

uses(TestCase::class);

it('keys every model by a string that cannot be counted or guessed', function () {
    $layout = ProjectLayout::current();
    $models = array_filter(
        array_map($layout->classForAppFile(...), $layout->phpFiles('app/Models')),
        fn (string $class): bool => is_subclass_of($class, Model::class) && ! is_a($class, Pivot::class, true),
    );
    $violations = [];

    foreach ($models as $class) {
        $model = new $class;

        if ($model->getIncrementing() || $model->getKeyType() !== 'string') {
            $violations[] = "{$class} has an auto-incrementing id, which lets anyone count and guess records: add `use HasUuids;` to the model and `\$table->uuid('id')->primary()` to its migration";
        }
    }

    expect($models)->not->toBeEmpty()
        ->and($violations)->toBeEmpty(implode(PHP_EOL, $violations));
});
