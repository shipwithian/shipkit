<?php

namespace App\Support\Architecture;

/**
 * Checks that the theme in `resources/css/app.css` stays readable when a project changes its
 * colours: WCAG 2.2 asks for 4.5:1 between text and what it sits on (1.4.3), and 3:1 for a focus
 * ring (1.4.11), in the light theme and the dark one.
 */
final readonly class ThemeContrast
{
    /**
     * The least contrast for each token and the surfaces it is shown on.
     *
     * @var list<array{token: string, surfaces: list<string>, minimum: float}>
     */
    private const array PAIRS = [
        ['token' => 'foreground', 'surfaces' => ['background', 'muted'], 'minimum' => 4.5],
        ['token' => 'card-foreground', 'surfaces' => ['card'], 'minimum' => 4.5],
        ['token' => 'popover-foreground', 'surfaces' => ['popover'], 'minimum' => 4.5],
        ['token' => 'primary-foreground', 'surfaces' => ['primary'], 'minimum' => 4.5],
        ['token' => 'secondary-foreground', 'surfaces' => ['secondary'], 'minimum' => 4.5],
        ['token' => 'accent-foreground', 'surfaces' => ['accent'], 'minimum' => 4.5],
        ['token' => 'muted-foreground', 'surfaces' => ['background', 'card', 'popover', 'muted'], 'minimum' => 4.5],
        ['token' => 'destructive', 'surfaces' => ['background', 'card', 'popover'], 'minimum' => 4.5],
        ['token' => 'destructive-foreground', 'surfaces' => ['destructive'], 'minimum' => 4.5],
        ['token' => 'success', 'surfaces' => ['background', 'card', 'popover'], 'minimum' => 4.5],
        ['token' => 'sidebar-foreground', 'surfaces' => ['sidebar'], 'minimum' => 4.5],
        ['token' => 'sidebar-primary-foreground', 'surfaces' => ['sidebar-primary'], 'minimum' => 4.5],
        ['token' => 'sidebar-accent-foreground', 'surfaces' => ['sidebar-accent'], 'minimum' => 4.5],
        ['token' => 'ring', 'surfaces' => ['background', 'card', 'popover'], 'minimum' => 3.0],
        ['token' => 'sidebar-ring', 'surfaces' => ['sidebar'], 'minimum' => 3.0],
    ];

    public function __construct(private string $css) {}

    /**
     * @return list<string>
     */
    public function violations(): array
    {
        $light = [...$this->tokens('@theme'), ...$this->tokens(':root')];
        $violations = [];

        foreach (['light' => $light, 'dark' => [...$light, ...$this->tokens('.dark')]] as $theme => $tokens) {
            $tokens = array_map(fn (string $colour): string => $this->resolve($colour, $tokens), $tokens);

            foreach (self::PAIRS as ['token' => $token, 'surfaces' => $surfaces, 'minimum' => $minimum]) {
                foreach ($surfaces as $surface) {
                    $colour = $this->luminance($tokens[$token] ?? '');
                    $behind = $this->luminance($tokens[$surface] ?? '');

                    if ($colour === null || $behind === null) {
                        $unreadable = $colour === null ? $token : $surface;
                        $violations[] = "{$theme} theme: --{$unreadable} is missing or not a solid oklch() or #rrggbb colour, so its contrast cannot be checked";

                        continue;
                    }

                    $ratio = (max($colour, $behind) + 0.05) / (min($colour, $behind) + 0.05);

                    if ($ratio < $minimum) {
                        $violations[] = sprintf('%s theme: --%s on --%s has a contrast of %.2f:1, below %.1f:1; change its lightness', $theme, $token, $surface, $ratio, $minimum);
                    }
                }
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * The custom properties of a rule, such as `:root`, by name without the dashes.
     *
     * @return array<string, string>
     */
    private function tokens(string $selector): array
    {
        if (! preg_match('/^'.preg_quote($selector, '/').'\s*\{([^}]*)\}/m', $this->css, $rule)) {
            return [];
        }

        preg_match_all('/--([\w-]+):\s*([^;]+);/', $rule[1], $matches);

        return array_combine($matches[1], $matches[2]);
    }

    /**
     * Follow a token that names another one, such as `var(--color-brand)`, to its colour.
     *
     * @param  array<string, string>  $tokens
     */
    private function resolve(string $colour, array $tokens): string
    {
        for ($depth = 0; $depth < 5 && preg_match('/^var\(--([\w-]+)\)$/', trim($colour), $reference); $depth++) {
            $colour = $tokens[$reference[1]] ?? '';
        }

        return $colour;
    }

    /**
     * A colour's relative luminance, as WCAG defines it, or null for a format this cannot read.
     */
    private function luminance(string $colour): ?float
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', trim($colour), $hex)) {
            [$red, $green, $blue] = array_map(function (string $channel): float {
                $value = hexdec($channel) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, array_slice($hex, 1));

            return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
        }

        if (! preg_match('/^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)\s*\)$/', trim($colour), $oklch)) {
            return null;
        }

        $lightness = (float) $oklch[1] / ($oklch[2] === '%' ? 100 : 1);
        $a = (float) $oklch[3] * cos(deg2rad((float) $oklch[4]));
        $b = (float) $oklch[3] * sin(deg2rad((float) $oklch[4]));

        // OKLab to linear sRGB: https://bottosson.github.io/posts/oklab/
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        $red = 4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s;
        $green = -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s;
        $blue = -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s;

        return 0.2126 * min(1, max(0, $red)) + 0.7152 * min(1, max(0, $green)) + 0.0722 * min(1, max(0, $blue));
    }
}
