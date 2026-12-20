<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Plain PHP template renderer with layout support.
 */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = null): void
    {
        $views = config('paths.views');
        $data['__view'] = $template;
        $data['__layout'] = $layout;

        ob_start();
        self::requireTemplate($views . '/' . $template . '.php', $data);
        $content = (string) ob_get_clean();

        if ($layout) {
            $layoutData = $data;
            $layoutData['content'] = $content;
            self::requireTemplate($views . '/' . $layout . '.php', $layoutData);
        } else {
            echo $content;
        }
    }

    public static function partial(string $template, array $data = []): void
    {
        $views = config('paths.views');
        self::requireTemplate($views . '/' . $template . '.php', $data);
    }

    private static function requireTemplate(string $file, array $data): void
    {
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$file}");
        }
        extract($data, EXTR_SKIP);
        require $file;
    }
}
