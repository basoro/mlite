<?php

namespace Plugins\Users;

use Systems\SiteModule;

class Site extends SiteModule
{
    public function init()
    {
        $this->tpl->set('users', function () {
            $result = [];
            $users = $this->db('mlite_users')->select(['id', 'username', 'fullname', 'description', 'avatar', 'email'])->toArray();

            foreach ($users as $key => $value) {
                $result[$value['id']] = $users[$key];
                $result[$value['id']]['avatar'] = url('uploads/users/' . $value['avatar']);
            }
            return $result;
        });
    }

    public function routes()
    {
        $this->route('login', function () {
            // Form login (termasuk verifikasi OTP) ditangani panel admin dengan
            // tema login.html, jadi arahkan ke sana alih-alih halaman 403.
            header('Location: ' . url(ADMIN));
            exit();
        });
    }

}
