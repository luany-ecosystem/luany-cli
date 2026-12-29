<?php

namespace LuanyCli\Support;

final class ProjectPath
{
    /** The directory in $variable of the project's .env (relative to the project, or absolute), else $default. */
    public static function fromEnv(string $basePath, string $variable, string $default): string
    {
        $basePath = rtrim($basePath, '/\\');
        try {
            $path = (string) EnvRepository::load($basePath)->get($variable, '');
        } catch (\Throwable) {
            $path = '';
        }
        if ($path === '') {
            return $basePath . '/' . $default;
        }

        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 ? rtrim($path, '/\\') : $basePath . '/' . trim($path, '/\\');
    }
}
