<?php

namespace App\Support\Scaffold;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One field `make:feature-resource` writes code for, given as `name:type`, `name:type:optional`
 * when it may stay empty, or `name:type:unique` when no two records share it.
 */
final readonly class ResourceField
{
    public const array TYPES = ['string', 'text', 'email', 'integer', 'date'];

    private const array RESERVED = ['id', 'can', 'created_at', 'updated_at', 'page', 'search', 'confirmation_token', 'channel', 'status', 'archived_at'];

    private function __construct(
        public string $name,
        public string $type,
        public bool $optional,
        public bool $unique,
    ) {}

    /**
     * @throws InvalidArgumentException when the definition is not one the command can write
     */
    public static function parse(string $definition): self
    {
        if (preg_match('/^([a-z][a-z0-9_]*):('.implode('|', self::TYPES).')(:optional|:unique)?$/', $definition, $match) !== 1) {
            throw new InvalidArgumentException("A field is name:type, such as phone:string, or phone:string:optional when it may stay empty; got \"{$definition}\". Types: ".implode(', ', self::TYPES).'.');
        }

        if (in_array($match[1], self::RESERVED, true)) {
            throw new InvalidArgumentException("\"{$match[1]}\" is taken by every record or tool. Give the field another name.");
        }

        return new self($match[1], $match[2], ($match[3] ?? '') === ':optional', ($match[3] ?? '') === ':unique');
    }

    public function label(): string
    {
        return Str::ucfirst(str_replace('_', ' ', $this->name));
    }

    public function variable(): string
    {
        return '$'.Str::camel($this->name);
    }

    public function isText(): bool
    {
        return in_array($this->type, ['string', 'text', 'email'], true);
    }

    public function phpType(): string
    {
        return ($this->optional ? '?' : '').($this->type === 'integer' ? 'int' : 'string');
    }

    /** The type in an array shape, as the validated input holds it: a form sends a number as text. */
    public function inputShape(): string
    {
        return $this->name.($this->optional ? '?' : '').': '.($this->type === 'integer' ? 'int|string' : 'string').($this->optional ? '|null' : '');
    }

    public function outputShape(): string
    {
        return $this->name.': '.($this->type === 'integer' ? 'int' : 'string').($this->optional ? '|null' : '');
    }

    /** The argument an Action takes, from the validated input. */
    public function validatedArgument(): string
    {
        $value = "\$validated['{$this->name}']";

        return match (true) {
            $this->type === 'integer' && $this->optional => "isset({$value}) ? (int) {$value} : null",
            $this->type === 'integer' => "(int) {$value}",
            $this->optional => "{$value} ?? null",
            default => $value,
        };
    }

    public function property(): string
    {
        $type = match ($this->type) {
            'integer' => 'int',
            'date' => 'CarbonImmutable',
            default => 'string',
        };

        return " * @property {$type}".($this->optional ? '|null' : '')." \${$this->name}";
    }

    public function column(): string
    {
        $column = match ($this->type) {
            'string' => "string('{$this->name}', 150)",
            'email' => "string('{$this->name}')",
            default => "{$this->type}('{$this->name}')",
        };

        $line = "            \$table->{$column}".($this->optional ? '->nullable()' : '').';';

        // Lower-casing can lengthen text, so the key has room to spare.
        return $line.($this->unique ? "\n            \$table->string('{$this->name}_key', 450)->unique();" : '');
    }

    public function rules(): string
    {
        $rules = [$this->optional ? 'nullable' : 'required', ...match ($this->type) {
            'string' => ['string', 'max:150'],
            'text' => ['string', 'max:5000'],
            'email' => ['string', 'email', 'max:255'],
            'integer' => ['integer', 'min:0', 'max:1000000'],
            default => ['date_format:Y-m-d'],
        }];

        return "            '{$this->name}' => ['".implode("', '", $rules)."'],";
    }

    public function fake(): string
    {
        $fake = match ($this->type) {
            'string' => str_contains($this->name, 'phone') ? 'fake()->phoneNumber()' : 'fake()->unique()->company()',
            'text' => 'fake()->sentence(12)',
            'email' => 'fake()->unique()->safeEmail()',
            'integer' => 'fake()->numberBetween(1, 500)',
            default => 'fake()->date()',
        };

        return "            '{$this->name}' => {$fake},";
    }

    /** A value that passes the rules, as a PHP literal. */
    public function sample(): string
    {
        return "'{$this->name}' => ".match ($this->type) {
            'string' => "'Sample'",
            'text' => "'A longer note.'",
            'email' => "'sample@example.com'",
            'integer' => '5',
            default => "'2027-03-01'",
        };
    }

    /** The value as the page and the tools show it. */
    public function shown(string $record): string
    {
        return "\${$record}->{$this->name}".match (true) {
            $this->type === 'date' && $this->optional => '?->toDateString()',
            $this->type === 'date' => '->toDateString()',
            default => '',
        };
    }

    /** What an AI client may send. */
    public function limit(): string
    {
        return match ($this->type) {
            'string' => 'text up to 150 characters',
            'text' => 'plain text up to 5,000 characters',
            'email' => 'an email address, such as name@example.com',
            'integer' => 'a whole number from 0 to 1,000,000',
            default => 'a date written YYYY-MM-DD, such as 2027-03-01',
        };
    }

    public function schema(bool $forUpdate): string
    {
        $type = $this->type === 'integer' ? 'integer' : 'string';

        return "            '{$this->name}' => \$schema->{$type}()".($this->optional ? '->nullable()' : '')."->description('{$this->label()}: {$this->limit()}.')".($this->optional || $forUpdate ? '' : '->required()').',';
    }

    public function outputSchema(): string
    {
        return "            '{$this->name}' => \$schema->".($this->type === 'integer' ? 'integer' : 'string').'()'.($this->optional ? '->nullable()' : '').',';
    }

    public function message(): string
    {
        return "            '{$this->name}.*' => 'Send {$this->name} as {$this->limit()}".($this->optional ? ', or null to leave it empty' : '').".',";
    }

    /** The field's control in the create and edit form. */
    public function control(string $record, bool $first): string
    {
        $attributes = ["defaultValue={{$record}?.{$this->name}".($this->optional ? ' ?? undefined' : '').'}', ...match ($this->type) {
            'string' => ['maxLength={150}'],
            'text' => ['maxLength={5000}', 'className="min-h-32"'],
            'email' => ['type="email"', 'maxLength={255}'],
            'integer' => ['type="number"', 'min={0}', 'max={1000000}'],
            default => ['type="date"'],
        }, ...($this->optional ? [] : ['required']), ...($first ? ['autoFocus'] : [])];
        $component = $this->type === 'text' ? 'Textarea' : 'Input';
        $optional = $this->optional ? "\n                        optional" : '';

        return <<<TSX
                                <FormField
                                    id={`\${name}-{$this->name}`}
                                    name="{$this->name}"
                                    label="{$this->label()}"{$optional}
                                    error={errors.{$this->name}}
                                >
                                    {(control) => <{$component} {...control} {$this->joined($attributes)} />}
                                </FormField>
            TSX;
    }

    /** The field in a column of its own, which a phone hides because the first cell repeats it. */
    public function cell(string $record): string
    {
        $value = "{{$record}.{$this->name}".($this->optional ? " ?? '—'" : '').'}';

        return $this->isText()
            ? '<TableCell className="text-muted-foreground px-4 py-3 whitespace-normal max-sm:hidden"><div className="'.($this->type === 'email' ? 'min-w-48' : 'min-w-32')." wrap-anywhere\">{$value}</div></TableCell>"
            : "<TableCell className=\"text-muted-foreground px-4 py-3 tabular-nums max-sm:hidden\">{$value}</TableCell>";
    }

    /** The field under the record's name: always, or on a phone only when it has its own column. */
    public function detail(string $record, bool $hasColumn): string
    {
        $value = "{$record}.{$this->name}";
        $classes = 'text-muted-foreground'.($hasColumn ? ' sm:hidden' : '').($this->type === 'text' ? ' line-clamp-2' : '');
        $line = "<p className=\"{$classes}\">".($this->type === 'text' ? '' : "{$this->label()}: ")."{{$value}}</p>";

        return $this->optional ? "{{$value} !== null && ({$line})}" : $line;
    }

    /**
     * @param  list<string>  $attributes
     */
    private function joined(array $attributes): string
    {
        return implode(' ', $attributes);
    }
}
