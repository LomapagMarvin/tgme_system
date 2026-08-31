<?php
/**
 * Reusable inline SVG icons for row-action buttons (View / Edit / Delete / Download / Print).
 * No external dependency (no icon-font/CDN) so it works fully offline.
 *
 * Usage:
 *   <?= icon_btn('view', 'employee_view.php?id=' . $e['id'], ['title' => 'View']) ?>
 *   <?= icon_btn('delete', '#', ['title' => 'Delete', 'onclick' => "return confirm('...')"]) ?>
 */

if (!function_exists('svg_icon')) {
    function svg_icon(string $name): string
    {
        $icons = [
            'view' => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
            'edit' => '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4Z"/>',
            'delete' => '<path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>',
            'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
            'print' => '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        ];
        $body = $icons[$name] ?? '';
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
             . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
    }
}

/**
 * Render an icon-only action link.
 *
 * @param string $name   view|edit|delete|download|print
 * @param string $href   URL (use '#' for JS-only actions)
 * @param array  $attrs  Extra attributes: title (also used for aria-label), onclick, target, class(extra)
 */
if (!function_exists('icon_btn')) {
    function icon_btn(string $name, string $href, array $attrs = []): string
    {
        $title = $attrs['title'] ?? ucfirst($name);
        $extraClass = trim('icon-btn icon-btn-' . $name . ' ' . ($attrs['class'] ?? ''));

        $attrString = '';
        foreach (['onclick', 'target'] as $key) {
            if (!empty($attrs[$key])) {
                $attrString .= ' ' . $key . '="' . $attrs[$key] . '"';
            }
        }

        return '<a href="' . htmlspecialchars($href) . '" class="' . htmlspecialchars($extraClass) . '" '
             . 'title="' . htmlspecialchars($title) . '" aria-label="' . htmlspecialchars($title) . '"'
             . $attrString . '>' . svg_icon($name) . '</a>';
    }
}
