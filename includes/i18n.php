<?php
declare(strict_types=1);

/**
 * JSON-based Internationalization (i18n) Loader
 * Loads structured Sinhala UI translations from lang/si.json (common + messages + pages.*).
 */

const APP_DEFAULT_LANG = 'si';

/**
 * Load and cache the full translation tree from lang/{lang}.json.
 */
function load_translations(string $lang = APP_DEFAULT_LANG): array
{
    static $cache = [];

    if (isset($cache[$lang])) {
        return $cache[$lang];
    }

    $safeLang = preg_replace('/[^a-zA-Z0-9_-]/', '', $lang) ?: APP_DEFAULT_LANG;
    $path     = APP_ROOT . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $safeLang . '.json';

    if (!is_file($path)) {
        $cache[$lang] = [];
        return [];
    }

    $raw = file_get_contents($path);
    if ($raw === false) {
        $cache[$lang] = [];
        return [];
    }

    try {
        $decoded      = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $cache[$lang] = is_array($decoded) ? $decoded : [];
    } catch (Throwable) {
        $cache[$lang] = [];
    }

    return $cache[$lang];
}

/**
 * Look up a translation string by dot-notation key (e.g. "common.nav.dashboard" or "pages.login.title").
 * Supports {placeholder} token replacement.
 */
function t(string $key, array $replace = [], ?string $lang = null): string
{
    $tree     = load_translations($lang ?? APP_DEFAULT_LANG);
    $segments = explode('.', $key);
    $value    = $tree;

    foreach ($segments as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            $value = $key;
            break;
        }
        $value = $value[$segment];
    }

    $text = is_scalar($value) ? (string) $value : $key;

    if (!empty($replace)) {
        $pairs = [];
        foreach ($replace as $k => $v) {
            $pairs['{' . $k . '}'] = (string) $v;
        }
        $text = strtr($text, $pairs);
    }

    return $text;
}

/**
 * HTML-escaped translation shorthand for templates.
 */
function te(string $key, array $replace = [], ?string $lang = null): string
{
    return e(t($key, $replace, $lang));
}
