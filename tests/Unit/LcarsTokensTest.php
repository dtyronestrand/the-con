<?php

/**
 * @return array<string, string>
 */
function lcarsTokens(string $theme): array
{
    $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/lcars-tokens.css');
    $read = function (string $selector) use ($css): array {
        preg_match('/^'.preg_quote($selector, '/').' \{(.*?)^\}/ms', $css, $block);
        preg_match_all('/--([\w-]+):\s*([^;]+);/', $block[1], $pairs);

        return array_combine($pairs[1], $pairs[2]);
    };

    $tokens = $read(':root');

    return $theme === 'red-alert'
        ? [...$tokens, ...$read(":root[data-theme='red-alert']")]
        : $tokens;
}

function lcarsLuminance(array $tokens, string $name): float
{
    $value = $tokens[$name];

    while (preg_match('/^var\(--([\w-]+)\)$/', $value, $match)) {
        $value = $tokens[$match[1]];
    }

    $channels = array_map(function (string $hex): float {
        $c = hexdec($hex) / 255;

        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, str_split(ltrim($value, '#'), 2));

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function lcarsContrast(array $tokens, string $a, string $b): float
{
    $l = [lcarsLuminance($tokens, $a), lcarsLuminance($tokens, $b)];

    return (max($l) + 0.05) / (min($l) + 0.05);
}

test('every block color that carries a label holds black text at AA', function (string $theme, string $role) {
    expect(lcarsContrast(lcarsTokens($theme), $role, 'ink-on-color'))->toBeGreaterThanOrEqual(4.5);
})->with(['standard', 'red-alert'])->with([
    'frame', 'action', 'nav-a', 'nav-b', 'nav-c', 'highlight', 'accent', 'signal-danger',
]);

test('body text is readable on every ground at AA', function (string $theme, string $ink, string $ground) {
    expect(lcarsContrast(lcarsTokens($theme), $ink, $ground))->toBeGreaterThanOrEqual(4.5);
})->with(['standard', 'red-alert'])->with(['ink', 'ink-muted'])->with(['ground', 'surface-100', 'surface-200']);
