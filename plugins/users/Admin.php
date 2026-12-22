<?php

namespace Plugins\Users;

use Systems\AdminModule;

class Admin extends AdminModule
{
    private $assign = [];

    public function navigation()
    {
        return [
            'Kelola'    => 'manage',
            'Data Pengguna' => 'data',
            'Tambah Baru'                => 'add'
        ];
    }

    public function getManage()
    {
      $sub_modules = [
        ['name' => 'Data Pengguna', 'url' => url([ADMIN, 'users', 'data']), 'icon' => 'users', 'desc' => 'Data pengguna'],
        ['name' => 'Tambah Baru', 'url' => url([ADMIN, 'users', 'add']), 'icon' => 'user-plus', 'desc' => 'Tambah pengguna baru'],
      ];
      return $this->draw('manage.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function apiSave()
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_write', 'users')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) $input = $_POST;
        
        $_POST = $input;

        $id = isset($_POST['id']) ? $_POST['id'] : null;

        // admin
        if ($id == 1) {
            $_POST['access'] = 'all';
        }

        // check if required fields are empty
        if (empty($_POST['username']) || empty($_POST['email'])) {
            return ['status' => 'error', 'message' => 'Username dan Email wajib diisi.'];
        }

        // check if user already exists
        if($id == null) {
          if ($this->_userAlreadyExists($_POST['username'])) {
            return ['status' => 'error', 'message' => 'Pengguna sudah terdaftar.'];
          }
        }
        
        // chech if e-mail adress is correct
        $_POST['email'] = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Email salah.'];
        }
        // validate password strength when a new password is supplied
        if (isset($_POST['password']) && $_POST['password'] === '********') {
            unset($_POST['password']); // masked placeholder, password is not changed
        }
        if (!empty($_POST['password'])) {
            if (($error = passwordStrengthError($_POST['password'])) !== null) {
                return ['status' => 'error', 'message' => $error];
            }
            if (isset($_POST['password_confirmation']) && $_POST['password_confirmation'] !== $_POST['password']) {
                return ['status' => 'error', 'message' => 'Konfirmasi password tidak cocok.'];
            }
        }

        // access and cap are already strings from frontend
        if (!isset($_POST['access'])) $_POST['access'] = 'dashboard';
        if (!isset($_POST['cap'])) $_POST['cap'] = '';
        $_POST['role'] = $this->_normalizeRoleInput($_POST['role'] ?? []);

        unset($_POST['save']);
        unset($_POST['status']); // mlite_users table does not have status column
        unset($_POST['password_confirmation']);

        if (!empty($_POST['password'])) {
            $_POST['password'] = password_hash($_POST['password'], PASSWORD_BCRYPT);
        } else {
            unset($_POST['password']);
        }

        if (!$id) {    // new
            try {
                $query = $this->db('mlite_users')->save($_POST);
            } catch (\Exception $e) {
                return ['status' => 'error', 'message' => $e->getMessage()];
            }
        } else {        // edit
            try {
                $query = $this->db('mlite_users')->where('id', $id)->save($_POST);
            } catch (\Exception $e) {
                return ['status' => 'error', 'message' => $e->getMessage()];
            }
        }

        if ($query) {
            return ['status' => 'success', 'message' => 'Pengguna berhasil disimpan.'];
        } else {
            return ['status' => 'error', 'message' => 'Gagal menyimpan pengguna.'];
        }
    }

    public function apiDelete($id = null)
    {
        $username = $this->core->checkAuth('POST');
        if (!$this->core->checkPermission($username, 'can_write', 'users')) {
            return ['status' => 'error', 'message' => 'Invalid User Permission Credentials'];
        }
        if (!$id) {
             $input = json_decode(file_get_contents('php://input'), true);
             $id = isset($input['id']) ? $input['id'] : null;
        }

        if (!$id) {
            return ['status' => 'error', 'message' => 'ID tidak ditemukan.'];
        }

        if ($id != 1 && $this->core->getUserInfo('id') != $id && ($user = $this->db('mlite_users')->oneArray($id))) {
            if ($this->db('mlite_users')->delete($id)) {
                if (is_array($user) && !empty($user['avatar'])) {
                    @unlink(UPLOADS."/users/".$user['avatar']);
                }
                return ['status' => 'success', 'message' => 'Pengguna berhasil dihapus.'];
            } else {
                return ['status' => 'error', 'message' => 'Tidak dapat menghapus pengguna.'];
            }
        }
        return ['status' => 'error', 'message' => 'Tidak diizinkan menghapus pengguna ini.'];
    }

    /**
    * users list
    */
    public function getIndex()
    {
        redirect(url([ADMIN, 'users', 'data']));
    }

    public function getData()
    {
        $rows = $this->db('mlite_users')->toArray();
        foreach ($rows as &$row) {
            if (empty($row['fullname'])) {
                $row['fullname'] = '----';
            }
            $row['role'] = implode(', ', $this->_parseRoles($row['role'] ?? ''));
            $row['editURL'] = url([ADMIN, 'users', 'edit', $row['id']]);
            $row['permURL'] = url([ADMIN, 'users', 'permission', $row['id']]);
            $row['delURL']  = url([ADMIN, 'users', 'delete', $row['id']]);
        }
        $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
        $this->core->addCSS(url([ADMIN, 'users', 'css']));
        $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
        $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
        return $this->draw('index.html', ['myId' => $this->core->getUserInfo('id'), 'users' => htmlspecialchars_array($rows)]);
    }

    /**
    * add new user
    */
    public function getAdd()
    {
        if($this->db('mlite_modules')->where('dir', 'kepegawaian')->oneArray()) {
          $this->_addInfoUser();
        }
        if (!empty($redirectData = getRedirectData())) {
            $this->assign['form'] = $redirectData;
        } else {
            $this->assign['form'] = ['username' => '', 'email' => '', 'fullname' => '', 'description' => '', 'role' => '', 'cap' => ''];
        }
        $this->_getInfoRole($this->assign['form']['role'] ?? '');

        $this->assign['title'] = 'Pengguna baru';
        $this->assign['modules'] = $this->_getModules('all');
        $this->assign['cap'] = [];
        if($this->db('mlite_modules')->where('dir', 'kepegawaian')->oneArray()) {
          $this->assign['cap'] = $this->_getInfoCap();
        }
        $this->assign['avatarURL'] = url(MODULES.'/users/img/default.png');
        $this->assign['usersForCopy'] = $this->_getUsersForCopy();

        return $this->draw('form.html', ['users' => htmlspecialchars_array($this->assign)]);
    }

    /**
    * edit user
    */
    public function getEdit($id)
    {
        if($this->db('mlite_modules')->where('dir', 'kepegawaian')->oneArray()) {
          $this->_addInfoUser();
        }
        $user = $this->db('mlite_users')->oneArray($id);

        if (!empty($user) && is_array($user)) {
            $this->assign['form'] = $user;
            $this->_getInfoRole($user['role'] ?? '');
            $this->assign['title'] = 'Sunting pengguna';
            $this->assign['modules'] = $this->_getModules(isset($user['access']) ? $user['access'] : null);
            $this->assign['cap'] = [];
            if($this->db('mlite_modules')->where('dir', 'kepegawaian')->oneArray()) {
              $this->assign['cap'] = $this->_getInfoCap(isset($user['cap']) ? $user['cap'] : null);
            }
            $this->assign['avatarURL'] = url(UPLOADS.'/users/'.(isset($user['avatar']) ? $user['avatar'] : 'default.png'));
            $this->assign['usersForCopy'] = $this->_getUsersForCopy();

            return $this->draw('form.html', ['users' => htmlspecialchars_array($this->assign)]);
        } else {
            redirect(url([ADMIN, 'users', 'data']));
        }
    }

    /**
    * save user data
    */
    public function postSave($id = null)
    {
        $errors = 0;

        // location to redirect
        if (!$id) {
            $location = url([ADMIN, 'users', 'add']);
        } else {
            $location = url([ADMIN, 'users', 'edit', $id]);
        }

        // admin
        if ($id == 1) {
            $_POST['access'] = ['all'];
        }

        // check if required fields are empty
        if (checkEmptyFields(['username', 'email', 'access'], $_POST)) {
            $this->notify('failure', 'Isian kosong.');
            redirect($location, $_POST);
        }

        // check if user already exists
        if($id == null) {
          if ($this->_userAlreadyExists($_POST['username'])) {
            $errors++;
            $this->notify('failure', 'Pengguna sudah terdaftar.');
          }
        }
        
        // chech if e-mail adress is correct
        $_POST['email'] = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors++;
            $this->notify('failure', 'Email salah');
        }
        // validate password strength when a new password is supplied
        if (isset($_POST['password']) && $_POST['password'] === '********') {
            unset($_POST['password']); // masked placeholder, password is not changed
        }
        if (isset($_POST['password']) && $_POST['password'] !== '') {
            if (($error = passwordStrengthError($_POST['password'])) !== null) {
                $errors++;
                $this->notify('failure', $error);
            } elseif (!isset($_POST['password_confirmation']) || $_POST['password_confirmation'] !== $_POST['password']) {
                $errors++;
                $this->notify('failure', 'Konfirmasi password tidak cocok.');
            }
        }
        unset($_POST['password_confirmation']);
        $_POST['role'] = $this->_normalizeRoleInput($_POST['role'] ?? []);
        // access to modules
        if ((count($_POST['access']) == count($this->_getModules())) || ($id == 1)) {
            $_POST['access'] = 'all';
        } else {
            $_POST['access'][] = 'dashboard';
            $_POST['access'] = implode(',', $_POST['access']);
        }

        if($_POST['cap'] == '') {
          $_POST['cap'] = [];
        }

        $_POST['cap'] = implode(',', $_POST['cap']);

        // CREATE / EDIT
        if (!$errors) {
            unset($_POST['save']);

            if (!empty($_POST['password'])) {
                $_POST['password'] = password_hash($_POST['password'], PASSWORD_BCRYPT);
            } else {
                unset($_POST['password']); // empty means "keep the current password"
            }

            if (($photo = isset_or($_FILES['photo']['tmp_name'], false)) || !$id) {
                $img = new \Systems\Lib\Image;

                if (empty($photo) && !$id) {
                    $photo = MODULES.'/users/img/default.png';
                }
                if ($img->load($photo)) {
                    if ($img->getInfos('width') < $img->getInfos('height')) {
                        $img->crop(0, 0, $img->getInfos('width'), $img->getInfos('width'));
                    } else {
                        $img->crop(0, 0, $img->getInfos('height'), $img->getInfos('height'));
                    }

                    if ($img->getInfos('width') > 512) {
                        $img->resize(512, 512);
                    }

                    if ($id) {
                        $user = $this->db('mlite_users')->oneArray($id);
                    }

                    $_POST['avatar'] = uniqid('avatar').".".$img->getInfos('type');
                }
            }

            if (!$id) {    // new
                $query = $this->db('mlite_users')->save($_POST);
            } else {        // edit
                $query = $this->db('mlite_users')->where('id', $id)->save($_POST);
            }

            if ($query) {
                if (isset($img) && $img->getInfos('width')) {
                    if (isset($user) && is_array($user) && !empty($user['avatar'])) {
                        unlink(UPLOADS."/users/".$user['avatar']);
                    }

                    $img->save(UPLOADS."/users/".$_POST['avatar']);
                }

                $this->notify('success', 'Pengguna berhasil disimpan.');
            } else {
                $this->notify('failure', 'Gagak menyimpan pengguna.');
            }

            redirect($location);
        }

        redirect($location, $_POST);
    }

    /**
    * remove user
    */
    public function getDelete($id)
    {
        if ($id != 1 && $this->core->getUserInfo('id') != $id && ($user = $this->db('mlite_users')->oneArray($id))) {
            if ($this->db('mlite_users')->delete($id)) {
                if (is_array($user) && !empty($user['avatar'])) {
                    unlink(UPLOADS."/users/".$user['avatar']);
                }

                $this->notify('success', 'Pengguna berhasil dihapus.');
            } else {
                $this->notify('failure', 'Tak dapat menghapus pengguna.');
            }
        }
        redirect(url([ADMIN, 'users', 'data']));
    }

    /**
    * manage user permissions
    */
    public function getPermission($id)
    {
        $user = $this->db('mlite_users')->oneArray($id);
        if (!$user) {
             redirect(url([ADMIN, 'users', 'data']));
        }

        $modules = $this->db('mlite_modules')->toArray();
        $permissions = [];
        
        foreach ($modules as $module) {
            $dir = $module['dir'];
            $details = $this->core->getModuleInfo($dir);
            $name = isset($details['name']) ? $details['name'] : $dir;
            
            $existing = $this->db('mlite_crud_permissions')
                ->where('user', $user['username'])
                ->where('module', $dir)
                ->oneArray();
            
            if (!$existing) {
                $existing = [
                    'can_create' => 'true',
                    'can_read' => 'true',
                    'can_update' => 'true',
                    'can_delete' => 'true'
                ];
            }
            
            // Nilai mentah dari database bisa 'true'/'false' atau '1'/'0' (data lama),
            // jadi jangan dibandingkan persis dengan 'true'.
            $permissions[] = [
                'dir' => $dir,
                'name' => $name,
                'can_create' => $this->core->normalizePermissionValue($existing['can_create']) === 'true',
                'can_read'   => $this->core->normalizePermissionValue($existing['can_read'])   === 'true',
                'can_update' => $this->core->normalizePermissionValue($existing['can_update']) === 'true',
                'can_delete' => $this->core->normalizePermissionValue($existing['can_delete']) === 'true',
            ];
        }
        
        return $this->draw('permission.html', ['user' => htmlspecialchars_array($user), 'permissions' => htmlspecialchars_array($permissions)]);
    }

    /**
    * save user permissions
    */
    public function postSavePermission($id)
    {
        $user = $this->db('mlite_users')->oneArray($id);
        if (!$user) {
             redirect(url([ADMIN, 'users', 'data']));
        }
        
        $modules = $this->db('mlite_modules')->toArray();
        foreach ($modules as $module) {
            $dir = $module['dir'];
            
            $can_create = isset($_POST['permissions'][$dir]['can_create']) ? 'true' : 'false';
            $can_read   = isset($_POST['permissions'][$dir]['can_read'])   ? 'true' : 'false';
            $can_update = isset($_POST['permissions'][$dir]['can_update']) ? 'true' : 'false';
            $can_delete = isset($_POST['permissions'][$dir]['can_delete']) ? 'true' : 'false';
            
            $existing = $this->db('mlite_crud_permissions')
                ->where('user', $user['username'])
                ->where('module', $dir)
                ->oneArray();
                
            $data = [
                'user' => $user['username'],
                'module' => $dir,
                'can_create' => $can_create,
                'can_read' => $can_read,
                'can_update' => $can_update,
                'can_delete' => $can_delete
            ];
            
            if ($existing) {
                $this->db('mlite_crud_permissions')->where('id', $existing['id'])->save($data);
            } else {
                $this->db('mlite_crud_permissions')->save($data);
            }
        }
        
        $this->notify('success', 'Hak akses pengguna berhasil disimpan.');
        redirect(url([ADMIN, 'users', 'permission', $id]));
    }

    private function _addInfoUser() {
        // get users
        $rows = $this->db('pegawai')->where('stts_aktif', '!=', 'KELUAR')->toArray();

        if (count($rows)) {
          $this->assign['user'] = [];
          foreach($rows as $row) {
              $this->assign['user'][] = $row;
          }
        }
    }

    /**
     * Get users with access for copy functionality
     * @return array
     */
    private function _getUsersForCopy() {
        $users = $this->db('mlite_users')
            ->select('id, username, fullname, access')
            ->where('id', '!=', 1) // Exclude admin user
            ->toArray();
        
        // Filter out empty or null access
        $filteredUsers = array_filter($users, function($user) {
            return !empty($user['access']) && $user['access'] !== 'dashboard';
        });
        
        return array_values($filteredUsers);
    }

    /**
    * list of active user roles
    * @return array
    */

    private function _getInfoRole($selectedRoles = null) {
      $role = array('pengguna','kasir','rekammedis','radiologi','laboratorium','paramedis','apoteker','medis','manajemen','admin');
      $selectedRoles = $this->_parseRoles($selectedRoles);
      if (count($role)) {
        $this->assign['role'] = [];
        foreach($role as $row) {
            $this->assign['role'][] = [
                'name' => $row,
                'attr' => in_array($row, $selectedRoles, true) ? 'selected' : ''
            ];
        }
      }
    }

    private function _parseRoles($roleValue): array
    {
        if (is_array($roleValue)) {
            return array_values(array_filter(array_map('trim', $roleValue)));
        }

        if (!is_string($roleValue) || trim($roleValue) === '') {
            return [];
        }

        $decoded = json_decode($roleValue, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('trim', $decoded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', $roleValue))));
    }

    private function _normalizeRoleInput($roleInput): string
    {
        $roles = $this->_parseRoles($roleInput);
        if (empty($roles)) {
            return '';
        }

        return implode(',', array_values(array_unique($roles)));
    }

    private function _getInfoCap($kd_poli = null)
    {
        $result = [];
        $rows = $this->db()->pdo()->prepare("SELECT kd_poli AS cap, nm_poli AS nm_cap FROM poliklinik UNION SELECT kd_bangsal AS cap, nm_bangsal AS nm_cap FROM bangsal");
        $rows->execute();
        $rows = $rows->fetchAll();

        if (!$kd_poli) {
            $kd_poliArray = [];
        } else {
            $kd_poliArray = explode(',', $kd_poli);
        }

        foreach ($rows as $row) {
            // Check if $row is valid array before accessing its elements
            if ($row && is_array($row) && isset($row['cap']) && isset($row['nm_cap'])) {
                if (empty($kd_poliArray)) {
                    $attr = '';
                } else {
                    if (in_array($row['cap'], $kd_poliArray)) {
                        $attr = 'selected';
                    } else {
                        $attr = '';
                    }
                }
                $result[] = ['cap' => $row['cap'], 'nm_cap' => $row['nm_cap'], 'attr' => $attr];
            }
        }
        return $result;
    }

    /**
    * list of active modules
    * @return array
    */
    private function _getModules($access = null)
    {
        $result = [];
        $rows = $this->db('mlite_modules')->toArray();

        if (!$access) {
            $accessArray = [];
        } else {
            $accessArray = explode(',', $access);
        }

        foreach ($rows as $row) {
            if ($row['dir'] != 'dashboard') {
                $details = $this->core->getModuleInfo($row['dir']);

                // Check if $details is valid array before accessing its elements
                if ($details && is_array($details)) {
                    if (empty($accessArray)) {
                        $attr = '';
                    } else {
                        if (in_array($row['dir'], $accessArray) || (isset($accessArray[0]) && $accessArray[0] == 'all')) {
                            $attr = 'selected';
                        } else {
                            $attr = '';
                        }
                    }
                    $result[] = [
                        'dir' => $row['dir'], 
                        'name' => isset($details['name']) ? $details['name'] : $row['dir'], 
                        'icon' => isset($details['icon']) ? $details['icon'] : 'folder', 
                        'attr' => $attr
                    ];
                }
            }
        }
        return $result;
    }

    /**
    * check if user already exists
    * @return array
    */
    private function _userAlreadyExists($username)
    {
        $count = $this->db('mlite_users')->where('username', $username)->count();
        if ($count > 0) {
            return true;
        } else {
            return false;
        }
    }

    public function getCss()
    {
        header('Content-type: text/css');
        echo $this->draw(MODULES.'/users/css/admin/users.css');
        exit();
    }

}
