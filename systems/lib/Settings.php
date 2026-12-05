<?php

namespace Systems\Lib;

class Settings
{

    protected $core;

    protected $cache = [];

    public function __construct(\Systems\Main $core)
    {
        $this->core = $core;
        $this->reload();
    }

    public function all()
    {
        return $this->cache;
    }

    public function reload()
    {
        $results = $this->core->db('mlite_settings')->toArray();
        foreach ($results as $result) {
            $this->cache[$result['module']][$result['field']] = $result['value'];
        }
    }

    public function get($module, $field = false)
    {
        if (substr_count($module, '.') == 1) {
            list($module, $field) = explode('.', $module);
        }

        // Check if module exists in cache
        if (!isset($this->cache[$module])) {
            return $field ? null : [];
        }

        if (empty($field)) {
            return $this->cache[$module];
        }

        // Check if field exists in module
        if (!isset($this->cache[$module][$field])) {
            return null;
        }

        return $this->cache[$module][$field];
    }

    public function set($module, $field, $value = false)
    {
        if (substr_count($module, '.') == 1) {
            $value = $field;
            list($module, $field) = explode('.', $module);
        }

        if ($value === false) {
            throw new \Exception('Value cannot be empty');
        }

        // save() hanya meng-update baris yang sudah ada. Tanpa cabang insert,
        // token lisensi (dan setting baru lain) dilaporkan tersimpan padahal
        // tidak pernah masuk ke database.
        $exists = $this->core->db('mlite_settings')->where('module', $module)->where('field', $field)->oneArray();

        if ($exists) {
            $saved = $this->core->db('mlite_settings')->where('module', $module)->where('field', $field)->save(['value' => $value]);
        } else {
            $saved = $this->core->db('mlite_settings')->save([
                'module' => $module,
                'field' => $field,
                'value' => $value
            ]);
        }

        if ($saved) {
            $this->cache[$module][$field] = $value;
            return true;
        }

        return false;
    }
}
