<?php
// Copyright (c) 2025-2026 Murilo Gomes <profmugomes.com.br>. All Rights Reserved.

// Licensed under the PolyForm Perimeter License 1.0.1.
// See LICENSE.md for details.

declare(strict_types=1);

namespace MiPhantRoute;

class MiPhantParts
{
    private static array $sURLs = [];

    public static function Load()
    {
        $sURLs = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

        if (empty($sURLs)) {
            $sURLs = '/';
        }

        $sURLParts = array_values(array_filter(explode('/', $sURLs)));
        self::$sURLs = [$sURLs, $sURLParts];
    }

    public static function getArrayURLs(): array
    {
        return self::$sURLs[1];
    }

    public static function getFullURL(): string
    {
        return implode('/', self::$sURLs[1]);
    }

    public static function checkURL(string $name): bool
    {
        if (preg_match('#^' . $name . '$#iu', self::$sURLs[0], $matches)) {
            $retorno = true;
        } else {
            $retorno = false;
        }

        return $retorno;
    }

    public static function getURL(int $number): string
    {
        return empty(self::$sURLs[1][$number]) ? '' : self::$sURLs[1][$number];
    }

    public static function getFirstURL(): string
    {
        return empty(self::$sURLs[1][0]) ? '' : self::$sURLs[1][0];
    }

    public static function getPenultimateURL(): string
    {
        return empty(self::$sURLs[1][count(self::$sURLs[1]) - 2]) ? '' : self::$sURLs[1][count(self::$sURLs[1]) - 2];
    }

    public static function getLastURL(): string
    {
        return end(self::$sURLs[1]);
    }
}
