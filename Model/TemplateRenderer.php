<?php
/**
 * SMCstylus_SeoLite – fallback template rendering.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

class TemplateRenderer
{
    /**
     * Replaces {name} {category} {price} {store} {brand} {short_description} {sep} {n} {attribute:CODE} (and any other {key} present
     * in $vars); unknown variables are removed, whitespace is collapsed and dangling separators are removed.
     *
     * @param string $template
     * @param array<string,string> $vars
     * @return string
     */
    public function render(string $template, array $vars): string
    {
        $out = preg_replace_callback(
            '/\{(\w+(?::\w+)?)\}/',
            static fn (array $m) => (string)($vars[$m[1]] ?? ''),
            $template
        );
        // Collapse whitespace, then drop separators left dangling by an empty variable ("A | | B", "A |").
        $kept = [];
        foreach (preg_split('/\s+/u', trim((string)$out), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if ($this->isSep($token) && ($kept === [] || $this->isSep(end($kept)))) {
                continue;
            }
            $kept[] = $token;
        }
        while ($kept && $this->isSep(end($kept))) {
            array_pop($kept);
        }
        return implode(' ', $kept);
    }

    /**
     * @param string $token
     * @return bool
     */
    private function isSep(string $token): bool
    {
        return (bool)preg_match('/^[|\x{2013}\x{2014}\x{00B7}\/:,-]$/u', $token);
    }
}
