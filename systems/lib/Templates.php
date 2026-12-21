<?php

namespace Systems\Lib;

class Templates
{

    private $data = [];

    private $tmp = 'tmp/';

    private $tags = [
                '{\*(.*?)\*}' => self::class . '::comment',
                '{noparse}(.*?){\/noparse}' => self::class . '::noParse',
                '{if: ([^}]*)}' => '<?php if ($1): ?>',
                '{else}' => '<?php else: ?>',
                '{elseif: ([^}]*)}' => '<?php elseif ($1): ?>',
                '{\/if}' => '<?php endif; ?>',
                '{loop: ([^}]*) as ([^}]*)=>([^}]*)}' => '<?php $counter = 0; foreach (%%$1 as $2=>$3): ?>',
                '{loop: ([^}]*) as ([^}]*)}' => '<?php $counter = 0; foreach (%%$1 as $key => $2): ?>',
                '{loop: ([^}]*)}' => '<?php $counter = 0; foreach (%%$1 as $key => $value): ?>',
                '{\/loop}' => '<?php $counter++; endforeach; ?>',
                '{\?(\=){0,1}([^}]*)\?}' => '<?php if(strlen("$1")) echo $2; else $2; ?>',
                '{(\$[a-zA-Z\-\._\[\]\'"0-9]+)}' => '<?php echo %%$1; ?>',
                '{(\$[a-zA-Z\-\._\[\]\'"0-9]+)\|e}' => '<?php echo htmlspecialchars(%%$1, ENT_QUOTES | ENT_HTML5, "UTF-8"); ?>',
                '{(\$[a-zA-Z\-\._\[\]\'"0-9]+)\|cut:([0-9]+)}' => '<?php echo str_limit(strip_tags(%%$1), $2); ?>',
                '{include: (.+?\.[a-z]{2,4})}' => '<?php include_once($this->includeView("$1")); ?>',
                '{template: (.+?\.[a-z]{2,4})}' => '<?php include_once(str_replace(url()."/", "", $mlite["theme"]."/$1")); ?>',
            ];

    public $core;

    public function __construct($object)
    {
        $this->core = $object;
        if (!file_exists($this->tmp)) {
            mkdir($this->tmp);
        }
    }

    public function set($name, $value)
    {
        $this->data[$name] = $value;

        return $this;
    }

    public function append($name, $value)
    {
        $this->data[$name][] = $value;
    }

    private function parse($content)
    {
        // replace tags with PHP
        foreach ($this->tags as $regexp => $replace) {
            if (strpos($replace, self::class) !== false) {
                $content = preg_replace_callback('#'.$regexp.'#s', $replace, $content);
            } else {
                $content = preg_replace('#'.$regexp.'#', $replace, $content);
            }
        }

        // replace variables
        if (preg_match_all('/(\$(?:[a-zA-Z0-9_-]+)(?:\.(?:(?:[a-zA-Z0-9_-][^\s]+)))*)/', $content, $matches)) {
            $matches = $this->organize_array($matches);
            usort($matches, function ($a, $b) {
                //return strlen($a[0]) < strlen($b[0]);
                $aLen = strlen($a[0]);
                $bLen = strlen($b[0]);
                if ($aLen === $bLen) {
                    return 0;
                }
                return $aLen < $bLen ? 1 : -1;
            });

            foreach ($matches as $match) {
                // $a.b to $a["b"]
                $rep = $this->replaceVariable($match[1]);
                $content = str_replace($match[0], $rep, $content);
            }
        }

        // remove spaces betweend %% and $
        $content = preg_replace('/\%\%\s+/', '%%', $content);

        // call cv() for signed variables
        if (preg_match_all('/\%\%(.)([a-zA-Z0-9_-]+)/', $content, $matches)) {
            $matches = $this->organize_array($matches);
            usort($matches, function ($a, $b) {
                //return strlen($a[2]) < strlen($b[2]);
                $aLen = strlen($a[2]);
                $bLen = strlen($b[2]);
                if ($aLen === $bLen) {
                    return 0;
                }
                return $aLen < $bLen ? 1 : -1;
            });

            foreach ($matches as $match) {
                if ($match[1] == '$') {
                    $content = str_replace($match[0], 'cv($'.$match[2].')', $content);
                } else {
                    $content = str_replace($match[0], $match[1].$match[2], $content);
                }
            }
        }

        return $content;
    }

    protected function organize_array($input)
    {
        for ($z = 0; $z < count($input); $z++) {
            for ($x = 0; $x < count($input[$z]); $x++) {
                $rt[$x][$z] = $input[$z][$x];
            }
        }

        return $rt;
    }

    private function execute($file, $counter = 0)
    {
        $normalizedFile = str_replace('\\', '/', $file);
        $normalizedTmp = rtrim(str_replace('\\', '/', $this->tmp), '/').'/';
        $pathInfo = pathinfo($file);

        // Use a unique cache filename per source template path to avoid collisions
        // between plugins that share the same basename (e.g. "rincian.html").
        if (strpos($normalizedFile, $normalizedTmp) === 0) {
            $tmpFile = $this->tmp.$pathInfo['basename'];
        } else {
            $extension = isset($pathInfo['extension']) ? '.'.$pathInfo['extension'] : '';
            $fileName = isset($pathInfo['filename']) ? $pathInfo['filename'] : $pathInfo['basename'];
            $templateKey = realpath($file) ?: $file;
            $tmpFile = $this->tmp.$fileName.'_'.substr(sha1($templateKey), 0, 12).$extension;
        }

        if (!is_file($file)) {
            echo "Template '$file' not found.";
        } else {
            $content = file_get_contents($file);

            if ($this->searchTags($content) && ($counter < 3)) {
                file_put_contents($tmpFile, $content);
                $content = $this->execute($tmpFile, ++$counter);
            }
            file_put_contents($tmpFile, $this->parse($content));

            // Safely extract template data with security checks
            if (is_array($this->data) && !empty($this->data)) {
                // Filter out potentially dangerous variables
                $safeData = array_filter($this->data, function($key) {
                    return !in_array($key, ['GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_ENV']);
                }, ARRAY_FILTER_USE_KEY);
                
                extract($safeData, EXTR_SKIP);
            }

            ob_start();
            include($tmpFile);
            // if (!DEV_MODE) {
            //     unlink($tmpFile);
            // }
            return ob_get_clean();
        }
    }

    /**
     * Berkas yang dipakai tag {include: ...}.
     *
     * Tag ini dulu meng-include berkas plugin secara langsung, sehingga view
     * yang dimuat lewat {include: ...} (mis. form.soap.html di manage.html)
     * tidak pernah memakai versi tema. Sekarang path-nya dilewatkan resolver
     * yang sama dengan draw().
     */
    public function includeView($path)
    {
        return $this->viewOverride(str_replace(url() . '/', '', $path));
    }

    /**
     * Cari versi tampilan plugin pada tema yang aktif.
     *
     * Path relatifnya mengikuti struktur plugin, atau cara lama tanpa
     * segmen "view":
     *   plugins/<modul>/view/<berkas> -> <tema>/plugins/<modul>/view/<berkas>
     *                                -> <tema>/<modul>/<berkas>
     *
     * Di panel admin, layout admin yang aktif (AdminTheme::dir()) dicek lebih
     * dulu daripada tema publik, sehingga setiap layout admin bisa membawa
     * tampilan plugin sendiri. Di luar panel admin, tema publik
     * `settings.theme` tetap dipakai seperti sebelumnya.
     */
    private function viewOverride($file)
    {
        $extension = pathinfo($file, PATHINFO_EXTENSION);

        if ($extension === '' || !preg_match('#plugins(\/[^"]*\/)view\/([^"]*\.'.$extension.')#', $file, $m)) {
            return $file;
        }

        $module = trim($m[1], '/');
        $view = $m[2];
        $themes = [];

        // Tema admin berbayar juga membawa override view publik plugin.
        // Dipakai di panel admin maupun halaman publik (Site).
        $themes[] = AdminTheme::dir();

        if (isset($this->core->settings) && is_object($this->core->settings)) {
            $themes[] = (string) $this->core->settings->get('settings.theme');
        }

        foreach (array_unique(array_filter($themes)) as $theme) {
            $candidates = [
                THEMES.'/'.$theme.'/plugins/'.$module.'/view/'.$view,
                THEMES.'/'.$theme.'/'.$module.'/'.$view,
            ];

            foreach ($candidates as $candidate) {
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return $file;
    }

    public function draw($file, $last = false)
    {
        $file = $this->viewOverride($file);

        $result = $this->execute($file);
        if (!$last) {
            return $result;
        } else {
            // Add null check to prevent deprecated warning
            if ($result !== null) {
                $result = str_replace(['*bracket*','*/bracket*'], ['{', '}'], $result);
                $result = str_replace('*dollar*', '$', $result);
            } else {
                $result = '';
            }

            return $result;
        }
    }

    public function noParse($content)
    {
        if (is_array($content)) {
            $content = $content[1];
        }
        
        // Add null check to prevent deprecated warning
        if ($content === null) {
            return '';
        }
        
        $content = str_replace(['{', '}'], ['*bracket*', '*/bracket*'], $content);
        return str_replace('$', '*dollar*', $content);
    }

    public function noParse_array($array)
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $array[$key] = $this->noParse_array($value);
            } else {
                $array[$key] = $this->noParse($value);
            }
        }
        return $array;
    }

    public function comment($content)
    {
        return '';
    }

    private function searchTags($content)
    {
        foreach ($this->tags as $regexp  => $replace) {
            if (preg_match('#'.$regexp.'#sU', $content, $matches)) {
                return true;
            }
        }
        return false;
    }

    private function replaceVariable($var)
    {
        if (strpos($var, '.') === false) {
            return $var;
        }

        return preg_replace('/\.([a-zA-Z\-_0-9]*(?![a-zA-Z\-_0-9]*(\'|\")))/', "['$1']", $var);
    }
}
