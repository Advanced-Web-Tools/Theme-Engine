<?php

namespace ThemeEngine\service\customization;

use response\Response;

/** Serves package assets and resolves Font Awesome CDN resources. */
final class CustomizationAssets
{
    private const FONT_AWESOME_CDN = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2';
    public const FONT_AWESOME_STYLESHEET = self::FONT_AWESOME_CDN . '/css/all.min.css';

    private const FONT_FILES = [
        'fa-solid-900.woff2',
        'fa-regular-400.woff2',
        'fa-brands-400.woff2',
        'fa-v4compatibility.woff2',
    ];

    public function __construct(private readonly string $root) {}

    public function defaultPreview(): Response
    {
        return $this->asset('default_preview.webp', 'image/png');
    }

    public function layoutCss(): Response
    {
        return $this->asset('layout.css', 'text/css');
    }

    public function themesCss(): Response
    {
        return $this->asset('themes.css', 'text/css');
    }

    public function themesJs(): Response
    {
        return $this->asset('themes.js', 'application/javascript');
    }

    public function previewThemeJs(): Response
    {
        return Response::make()->file(PACKAGES . 'Dashboard/views/assets/js/theme.js')->asJs();
    }

    public function fontAwesomeCss(): Response
    {
        return Response::make(302)->header('Location', self::FONT_AWESOME_STYLESHEET);
    }

    public function fontAwesomeFont(array|string $params): Response
    {
        $font = is_array($params) ? ($params['font'] ?? null) : null;
        if (!in_array($font, self::FONT_FILES, true)) {
            return Response::make(404)->asText();
        }
        return Response::make(302)->header('Location', self::FONT_AWESOME_CDN . '/webfonts/' . $font);
    }

    private function asset(string $file, string $mime): Response
    {
        return Response::make()->file($this->root . '/assets/' . $file)->as($mime);
    }
}
