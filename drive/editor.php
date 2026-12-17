<?php
declare(strict_types=1);

// Compatibility entry point for saved links and existing Drive surfaces.
$query = [];
foreach (['archivo', 'ventana', 'ruta'] as $parameter) {
    if (isset($_GET[$parameter]) && is_string($_GET[$parameter])) {
        $query[$parameter] = $_GET[$parameter];
    }
}
header('Cache-Control: private, no-store');
header('Location: text-editor/index.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''), true, 302);
