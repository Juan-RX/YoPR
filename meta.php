<?php
// Meta y rutas declarativas por página
function set_page(string $title, string $slug = null): void {
    // Guarda en variables globales para que header.php y otros las lean
    $GLOBALS['PAGE_TITLE'] = $title;
    $GLOBALS['PAGE_SLUG']  = $slug ? '/' . trim($slug, '/') : current_path();
}

function page_title(): string {
    return $GLOBALS['PAGE_TITLE'] ?? 'YoPracticando';
}

function page_url(): string {
    return $GLOBALS['PAGE_SLUG'] ?? current_path();
}

function current_path(): string {
    $p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return rtrim($p, '/') === '' ? '/' : rtrim($p, '/');
}

// Helper para imprimir <title> y canonical
function print_head_tags(): void {
    $t = htmlspecialchars(page_title(), ENT_QUOTES, 'UTF-8');
    $u = htmlspecialchars('https://' . $_SERVER['HTTP_HOST'] . page_url(), ENT_QUOTES, 'UTF-8');
    echo "<title>{$t}</title>\n<link rel=\"canonical\" href=\"{$u}\">";
}

// Helper para generar links por slug (evitas hardcodear .php)
function url(string $slug): string {
    return '/' . trim($slug, '/');
}
