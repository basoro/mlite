<?php

namespace Systems\Lib;

class Router
{

    private $routes = array();

    private $patterns = array(
        ':any' => '.*',
        ':int' => '[0-9]+',
        ':str' => '[a-zA-Z0-9_-]+',
    );

    public function set($pattern, $callback)
    {
        $pattern = str_replace('/', '\/', $pattern);

        $this->routes[$pattern] = $callback;
    }

    public function execute($returnPath = false)
    {
        if (empty($path) && empty($_SERVER['PATH_INFO'])) {
            $_SERVER['PATH_INFO'] = explode("?", $_SERVER['REQUEST_URI'])[0];
        }

        // PATH_INFO kadang sudah relatif terhadap skrip (mis. akses lewat
        // /admin/index.php/settings/...). Buang prefix direktori admin hanya
        // bila memang ada di awal path; tanpa pengecekan awal, potongan
        // "/admin" di dalam parameter (slug "admin_modern") ikut terbuang
        // sehingga rute menjadi "tokoinstall_modern" dan method tidak ditemukan.
        $pathInfo = '/' . ltrim((string) $_SERVER['PATH_INFO'], '/');
        $url = rtrim(dirname($_SERVER["SCRIPT_NAME"]), '/');

        if (!empty($url)) {
            if ($pathInfo === $url) {
                $pathInfo = '';
            } elseif (strpos($pathInfo, $url . '/') === 0) {
                $pathInfo = substr($pathInfo, strlen($url));
            }
        }

        $url = trim($pathInfo, '/');

        // Debug Log
        // file_put_contents(BASE_DIR.'/tmp/router_debug.txt', date('Y-m-d H:i:s')." URL: $url\nRoutes: ".print_r(array_keys($this->routes), true)."\n", FILE_APPEND);

        if ($returnPath) {
            return $url;
        }

        $patterns = '/('.implode('|', array_keys($this->patterns)).')/';
        uksort($this->routes, function ($a, $b) use ($patterns) {
            $pointsA = preg_match_all('/(\/)/', $a);
            $pointsB = preg_match_all('/(\/)/', $b);

            if ($pointsA == $pointsB) {
                $pointsA = preg_match_all($patterns, $a);
                $pointsB = preg_match_all($patterns, $b);
            }

            return $pointsA <=> $pointsB;
        });

        foreach ($this->routes as $pattern => $callback) {
            if (strpos($pattern, ':') !== false) {
                $pattern = str_replace(array_keys($this->patterns), array_values($this->patterns), $pattern);
            }
            if (preg_match('#^'.$pattern.'$#', $url, $params) === 1) {
                array_shift($params);
                // PHP 8+ compatible parameter processing
                $params = array_map(function ($val) {
                    return $val ?: null;
                }, $params);

                return $callback(...array_values($params));
            }
        }

        Event::call('router.notfound');
    }

    public function changeRoute($path)
    {
        $_SERVER['PATH_INFO'] = $path;
    }
}
