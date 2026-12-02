<?php

declare(strict_types=1);

// Security headers for this website's own pages (also previews, media, robots.txt and sitemap.xml).
// The CMS under /admin and its JSON API keep their fixed, strict headers and ignore this file.
//
// An entry replaces the core default, `null` removes it, and a header set by a route always wins.
// The core additionally sends X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN,
// Referrer-Policy: strict-origin-when-cross-origin and, over HTTPS, Strict-Transport-Security.
//
// The policy below allows only resources from this website itself: no inline scripts and no
// third-party hosts; inline styles stay allowed. Extend it for what your templates load, for example
//   font-src 'self' https://fonts.gstatic.com;  script-src 'self' https://analytics.example;
// The embeddable CMS parts (comments, popups, statistics) work with it unchanged. Keep blob: in
// img-src and media-src, otherwise unsaved uploads are missing in the CMS "Vorschau".
return [
    'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob:; "
        . "style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'",
    'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
];
