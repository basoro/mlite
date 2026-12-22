<?php

namespace Plugins\Modules;

use Systems\AdminModule;
use Systems\Lib\License;

class Admin extends AdminModule
{
    public function navigation()
    {
        return [
            'Kelola' => 'manage',
            'Daftar Modul' => 'data',
            'Unggah' => 'upload'
        ];
    }

    public function getManage()
    {
        $sub_modules = [
            ['name' => 'Daftar Modul', 'url' => url([ADMIN, 'modules', 'data']), 'icon' => 'plug', 'desc' => 'Modul aktif dan tidak aktif'],
            ['name' => 'Unggah Modul', 'url' => url([ADMIN, 'modules', 'upload']), 'icon' => 'upload', 'desc' => 'Unggah paket modul baru'],
        ];
        return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    /**
     * list of active/inactive modules
     */
    public function getData($type = 'active')
    {
        $this->core->addCSS(url('assets/css/datatables.min.css'));
        $this->core->addJS(url('assets/jscripts/datatables.min.js'));
        $modules = $this->_modulesList($type);

        // Ensure $modules is always an array
        if (!is_array($modules)) {
            $modules = [];
        }

        return $this->draw('manage.html', ['modules' => array_chunk($modules, 2), 'tab' => $type]);
    }

    /**
     * module upload
     */
    public function getUpload()
    {
        return $this->draw('upload.html');
    }

    /**
     * module extract
     */
    public function postExtract()
    {
        if (isset($_FILES['zip_module']['tmp_name']) && !FILE_LOCK) {
            $backURL = url([ADMIN, 'modules', 'upload']);
            $cekUpload = validateUploadedFile(
                $_FILES['zip_module'],
                ['zip'],
                ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip'],
                50 * 1024 * 1024 // maks 50MB per paket modul
            );
            if (isset($cekUpload['error'])) {
                $this->notify('failure', $cekUpload['error']);
                redirect($backURL);
            }
            $file = $_FILES['zip_module']['tmp_name'];

            // Verify ZIP and check for malicious files
            $zip = zip_open($file);
            $modules = array();
            while ($entry = zip_read($zip)) {
                $entryName = zip_entry_name($entry);

                // Security check: Prevent path traversal and malicious file extensions
                if (
                    strpos($entryName, '..') !== false ||
                    preg_match('/\.(php|phtml|php3|php4|php5|phps|exe|sh|bash)$/i', $entryName) && !preg_match('/^(.*?)\/(Info\.php|Admin\.php|Site\.php|index\.html)$/', $entryName)
                ) {
                    $this->notify('failure', 'Modul mengandung file yang tidak diizinkan atau path traversal.');
                    redirect($backURL);
                }

                if (preg_match('/^(.*?)\/Info.php$/', $entryName, $matches)) {
                    $modules[] = ['path' => $matches[0], 'name' => $matches[1]];
                }

                if (strpos($entryName, '/') === false) {
                    $this->notify('failure', 'Modul tidak benar atau rusak.');
                    redirect($backURL);
                }
            }

            // Extract to modules
            $zip = new \ZipArchive;
            if ($zip->open($file) === true) {
                foreach ($modules as $module) {
                    // Security check: Validate module name
                    if (!preg_match('/^[a-zA-Z0-9_]+$/', $module['name'])) {
                        $this->notify('failure', 'Nama modul tidak valid.');
                        continue;
                    }

                    if (file_exists(MODULES . '/' . $module['name'])) {
                        $tmpName = md5(time() . rand(1, 9999));
                        file_put_contents('tmp/' . $tmpName, $zip->getFromName($module['path']));
                        $info_new = include('tmp/' . $tmpName);
                        $info_old = include(MODULES . '/' . $module['name'] . '/Info.php');
                        unlink('tmp/' . $tmpName);

                        if (cmpver($info_new['version'], $info_old['version']) <= 0) {
                            $this->notify('failure', 'Modul yang diunggah memiliki versi lebih lama atau sama dengan yang sudah terpasang.');
                            continue;
                        }
                    }
                    $this->unzip($file, MODULES . '/' . $module['name'], $module['name']);
                }

                $this->notify('success', 'Modul berhasil ditambahkan. Buka halaman <b>Nonaktif</b> dan aktifkan modul itu.');
            } else {
                $this->notify('failure', 'Modul tidak benar atau rusak.');
            }
        }

        redirect($backURL);
    }

    public function getInstall($dir)
    {
        $files = [
            'info' => MODULES . '/' . $dir . '/Info.php',
            'admin' => MODULES . '/' . $dir . '/Admin.php',
            'site' => MODULES . '/' . $dir . '/Site.php'
        ];

        if ((file_exists($files['info']) && file_exists($files['admin'])) || (file_exists($files['info']) && file_exists($files['site']))) {
            $core = $this->core;
            $info = include($files['info']);
            if (!empty($info['requires']) && !License::can($dir)) {
                $this->notify('failure', 'Tidak dapat mengaktifkan modul %s karena belum termasuk dalam lisensi Anda.', $dir);
            } elseif (!$this->checkCompatibility(isset_or($info['compatibility']))) {
                $this->notify('failure', 'Tidak dapat memasang modul %s karena sudah lawas. Silahkan update modul dan coba lagi.', $dir);
            } elseif ($this->db('mlite_modules')->save(['dir' => $dir, 'sequence' => $this->db('mlite_modules')->count()])) {
                try {
                    if (isset($info['install'])) {
                        $info['install']();
                    }

                    $this->notify('success', 'Modul %s berhasil diaktifkan.', $dir);
                } catch (\Throwable $e) {
                    // Gagal install: hapus kembali baris modul agar status tidak setengah terpasang
                    // dan admin bisa mencoba mengaktifkan lagi setelah masalah diperbaiki.
                    $this->db('mlite_modules')->where('dir', $dir)->delete();
                    $this->notify('failure', 'Gagal memasang modul %s: %s', $dir, $e->getMessage());
                }
            } else {
                $this->notify('failure', 'Tidak dapat mengaktifkan modul %s.', $dir);
            }
        } else {
            $this->notify('failure', 'Tidak dapat mengaktifkan modul %s, sebab berkas kurang lengkap.', $dir);
        }

        redirect(url([ADMIN, 'modules', 'data', 'inactive']));
    }

    public function getUninstall($dir)
    {
        // Ensure BASIC_MODULES json_decode returns an array
        $basicModules = json_decode(BASIC_MODULES, true);
        if (!is_array($basicModules)) {
            $basicModules = [];
        }

        if (in_array($dir, $basicModules)) {
            $this->notify('failure', 'Tidak dapat menonaktifkan modul %s.', $dir);
            redirect(url([ADMIN, 'modules', 'data', 'active']));
        }

        if ($this->db('mlite_modules')->delete('dir', $dir)) {
            $core = $this->core;
            $info = include(MODULES . '/' . $dir . '/Info.php');

            if (isset($info['uninstall'])) {
                $info['uninstall']();
            }

            $this->notify('success', 'Modul %s berhasil dinonaktifkan.', $dir);
        } else {
            $this->notify('failure', 'Tidak dapat menonaktifkan modul %s.', $dir);
        }

        redirect(url([ADMIN, 'modules', 'data', 'active']));
    }

    public function getRemove($dir)
    {
        // Security: Prevent path traversal
        if (strpos($dir, '..') !== false || strpos($dir, '/') !== false) {
            $this->notify('failure', 'Invalid module directory.');
            redirect(url([ADMIN, 'modules', 'data', 'inactive']));
        }

        // Ensure BASIC_MODULES json_decode returns an array
        $basicModules = json_decode(BASIC_MODULES, true);
        if (!is_array($basicModules)) {
            $basicModules = [];
        }

        if (in_array($dir, $basicModules)) {
            $this->notify('failure', 'Tidak dapat menghapus berkas-berkas modul %s.', $dir);
            redirect(url([ADMIN, 'modules', 'data', 'inactive']));
        }

        $path = MODULES . '/' . $dir;
        if (is_dir($path)) {
            if (deleteDir($path)) {
                $this->notify('success', 'Berkas-berkar modul %s sudah berhasil dihapus.', $dir);
            } else {
                $this->notify('failure', 'Tidak dapat menghapus berkas-berkas modul %s.', $dir);
            }
        }
        redirect(url([ADMIN, 'modules', 'data', 'inactive']));
    }

    public function getDetails($dir)
    {
        $files = [
            'info' => MODULES . '/' . $dir . '/Info.php',
            'readme' => MODULES . '/' . $dir . '/ReadMe.md'
        ];

        $module = $this->core->getModuleInfo($dir);

        // Ensure description exists and is not null before processing
        if (isset($module['description']) && $module['description'] !== null) {
            $module['description'] = $this->tpl->noParse($module['description']);
        } else {
            $module['description'] = '';
        }

        $module['last_modified'] = date("Y-m-d", filemtime($files['info']));

        // ReadMe.md
        if (file_exists($files['readme'])) {
            $parsedown = new \Systems\Lib\Parsedown();
            $readmeContent = file_get_contents($files['readme']);
            if ($readmeContent !== false && $readmeContent !== null) {
                $module['readme'] = $parsedown->text($this->tpl->noParse($readmeContent));
            } else {
                $module['readme'] = '';
            }
        }

        $this->tpl->set('module', $module);
        echo $this->tpl->draw(MODULES . '/modules/view/admin/details.html', true);
        exit();
    }

    private function _modulesList($type)
    {
        // Ensure we get a valid array from database
        $dbQuery = $this->db('mlite_modules')->toArray();
        if (!is_array($dbQuery)) {
            $dbQuery = [];
        }

        $dbModules = array_column($dbQuery, 'dir');
        if (!is_array($dbModules)) {
            $dbModules = [];
        }

        $result = [];

        // Ensure glob returns a valid array
        $directories = glob(MODULES . '/*', GLOB_ONLYDIR);
        if (!is_array($directories)) {
            $directories = [];
        }

        foreach ($directories as $dir) {
            $dir = basename($dir);
            $files = [
                'info' => MODULES . '/' . $dir . '/Info.php',
                'admin' => MODULES . '/' . $dir . '/Admin.php',
                'site' => MODULES . '/' . $dir . '/Site.php'
            ];

            if ($type == 'active') {
                $inArray = in_array($dir, $dbModules);
            } else {
                $inArray = !in_array($dir, $dbModules);
            }

            if (((file_exists($files['info']) && file_exists($files['admin'])) || (file_exists($files['info']) && file_exists($files['site']))) && $inArray) {
                $details = $this->core->getModuleInfo($dir);

                // Ensure $details is an array
                if (!is_array($details)) {
                    $details = [];
                }

                // Add default values for required keys to prevent undefined array key warnings
                $details = array_merge([
                    'name' => ucfirst($dir),
                    'version' => '1.0',
                    'icon' => 'plug',
                    'description' => '',
                    'author' => '',
                    'category' => '',
                    'compatibility' => '6.0.0'
                ], $details);

                // Ensure description exists and is not null before processing
                if (isset($details['description']) && $details['description'] !== null) {
                    $details['description'] = $this->tpl->noParse($details['description']);
                } else {
                    $details['description'] = '';
                }

                $features = $this->core->getModuleNav($dir);

                // Ensure $features is an array
                if (!is_array($features)) {
                    $features = [];
                }
                $other = [];
                $urls = [
                    'url' => (is_array($features) && !empty($features) ? url([ADMIN, $dir, array_shift($features)]) : '#'),
                    'uninstallUrl' => url([ADMIN, 'modules', 'uninstall', $dir]),
                    'removeUrl' => url([ADMIN, 'modules', 'remove', $dir]),
                    'installUrl' => url([ADMIN, 'modules', 'install', $dir]),
                    'detailsUrl' => url([ADMIN, 'modules', 'details', $dir])
                ];

                $other['installed'] = $type == 'active' ? true : false;

                // Ensure BASIC_MODULES json_decode returns an array
                $basicModules = json_decode(BASIC_MODULES, true);
                if (!is_array($basicModules)) {
                    $basicModules = [];
                }

                if (in_array($dir, $basicModules)) {
                    $other['basic'] = true;
                } else {
                    $other['basic'] = false;
                }

                $other['compatible'] = $this->checkCompatibility(isset_or($details['compatibility'], '6.0.0'));
                $result[] = $details + $urls + $other;
            }
        }
        return $result;
    }

    private function unzip($zipFile, $to, $path = '/')
    {
        $path = trim($path, '/');
        $zip = new \ZipArchive;
        $zip->open($zipFile);

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);

            if (empty($path) || strpos($filename, $path) == 0) {
                $file = $to . '/' . str_replace($path, '', $filename);
                if (!file_exists(dirname($file))) {
                    mkdir(dirname($file), 0777, true);
                }

                if (substr($file, -1) != '/') {
                    file_put_contents($to . '/' . str_replace($path, '', $filename), $zip->getFromIndex($i));
                }
            }
        }

        $zip->close();
    }

    private function checkCompatibility($version)
    {
        $systemVersion = $this->settings('settings', 'version');
        $version = str_replace(['.', '*'], ['\\.', '[0-9]+'], $version);
        return preg_match('/^' . $version . '[a-z]*$/', $systemVersion);
    }
}
