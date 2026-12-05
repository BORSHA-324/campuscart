<?php

declare(strict_types=1);

/**
 * The "V" in MVC: turns a template in views/ into HTML.
 *
 *     View::render('listings/show', ['listing' => $listing]);   // prints the page
 *     $html = View::fetch('partials/listing-card', ['item' => $row]);   // returns it
 *
 * Each template runs in its own function scope and only sees the variables it
 * is given. A layout file can therefore never overwrite a page's variables by
 * accident (that is how the messages page once lost its $active variable to the
 * navbar's $active helper).
 *
 * Template names are like "folder/name" (lower-case letters, digits, "-" and "_"),
 * so a name from user input can never point outside views/.
 */
final class View
{
    private static ?string $basePath = null;

    /** Prints a template. */
    public static function render(string $template, array $data = []): void
    {
        echo self::fetch($template, $data);
    }

    /** Returns a template's output as a string (for JSON answers that contain HTML). */
    public static function fetch(string $template, array $data = []): string
    {
        $file = self::path($template);
        $level = ob_get_level();
        ob_start();
        try {
            self::runTemplate($file, $data);
            return (string) ob_get_clean();
        } catch (Throwable $e) {
            // Drop half-rendered output (also from nested templates), then report the error.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    public static function exists(string $template): bool
    {
        return self::isValidName($template) && is_file(self::file($template));
    }

    /** Full path of a template file. Throws for invalid names and missing files. */
    public static function path(string $template): string
    {
        if (!self::isValidName($template)) {
            throw new InvalidArgumentException("Invalid view name: $template");
        }
        $file = self::file($template);
        if (!is_file($file)) {
            throw new RuntimeException("View not found: $template");
        }
        return $file;
    }

    /** Folder that holds the templates (tests point this at their own folder). */
    public static function setBasePath(?string $path): void
    {
        self::$basePath = $path === null ? null : rtrim($path, '/\\');
    }

    public static function basePath(): string
    {
        return self::$basePath ?? APP_ROOT . '/views';
    }

    private static function isValidName(string $template): bool
    {
        return (bool) preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $template);
    }

    private static function file(string $template): string
    {
        return self::basePath() . '/' . $template . '.php';
    }

    /**
     * Runs the template with only $data as its variables. EXTR_SKIP keeps the
     * two parameter names from being replaced by data keys.
     */
    private static function runTemplate(string $__file, array $__data): void
    {
        extract($__data, EXTR_SKIP);
        unset($__data);
        require $__file;
    }
}
