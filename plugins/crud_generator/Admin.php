<?php
namespace Plugins\Crud_Generator;

use Systems\AdminModule;

class Admin extends AdminModule
{

    public function navigation()
    {
        return [
            'Kelola'   => 'manage',
            'Generator CRUD' => 'data',
        ];
    }

    public function getManage(){
        $sub_modules = [
            ['name' => 'Generator CRUD', 'url' => url([ADMIN, 'crud_generator', 'data']), 'icon' => 'magic', 'desc' => 'Buat modul CRUD dari tabel database'],
            ['name' => 'Daftar Ikon', 'url' => url([ADMIN, 'crud_generator', 'icons']), 'icon' => 'font', 'desc' => 'Daftar ikon yang tersedia'],
        ];
        return $this->draw('index.html', ['sub_modules' => htmlspecialchars_array($sub_modules)]);
    }

    public function getData(){
        $this->_addHeaderFiles();
        return $this->draw('manage.html');
    }

    public function postSaveAddTable()
    {
      $table_name = isset($_POST['table_name']) ? $_POST['table_name'] : '';
      $column_name = isset($_POST['column_name']) ? $_POST['column_name'] : [];
      $column_type = isset($_POST['column_type']) ? $_POST['column_type'] : [];
      $column_length = isset($_POST['column_length']) ? $_POST['column_length'] : [];
      $column_default = isset($_POST['column_default']) ? $_POST['column_default'] : [];
      
      $table_data = array();
      for($i=0; $i < count($column_name); $i++){
        $table_data[] = array(
          'column_name' => $column_name[$i], 
          'column_type' => $column_type[$i], 
          'column_length' => $column_length[$i], 
          'column_default' => isset_or($column_default[$i], '') 
        );
      }

      if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
        $c_query = "CREATE TABLE IF NOT EXISTS ". $table_name ." (";
        $c_query .= "id INTEGER PRIMARY KEY AUTOINCREMENT, ";
        foreach($table_data as $key => $value){
          if($value['column_type'] =='INT' || $value['column_type'] =='VARCHAR') {
            $c_query .= $value['column_name'] . " " . $value['column_type'] . "(" . $value['column_length'] . ") " . $value['column_default'] . ",";
          } else {
            $c_query .= $value['column_name'] . " " . $value['column_type'] . " " . $value['column_default'] . ",";
          }
        }
        $c_query = substr_replace($c_query,"",-1);
        $c_query .= ");";
      } else {
        $c_query = "CREATE TABLE IF NOT EXISTS ". $table_name ." (";
        $c_query .= "id INT(10) NOT NULL AUTO_INCREMENT PRIMARY KEY, ";
        foreach($table_data as $key => $value){
          if($value['column_type'] =='INT' || $value['column_type'] =='VARCHAR') {
            $c_query .= $value['column_name'] . " " . $value['column_type'] . "(" . $value['column_length'] . ") " . $value['column_default'] . ",";
          } else {
            $c_query .= $value['column_name'] . " " . $value['column_type'] . " " . $value['column_default'] . ",";
          }
        }
        $c_query = substr_replace($c_query,"",-1);
        $c_query .= ") ENGINE=InnoDB DEFAULT CHARSET=latin1;";
      }

      try {
        $query = $this->db()->pdo()->exec($c_query);
        $data = array(
          'status' => 'success', 
          'msg' => 'Tabel baru telah ditambahkan'
        );
      } catch (\PDOException $e) {
        $data = array(
          'status' => 'error', 
          'msg' => 'Gagal membuat tabel: ' . $e->getMessage() . '. Query: ' . $c_query
        );
      }

      echo json_encode($data); 
      exit();
    }    

    public function postDatabase()
    {
      if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
        $get_table = $this->db()->pdo()->prepare("SELECT name AS TABLE_NAME FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
      } else {
        $database = DBNAME;
        $get_table = $this->db()->pdo()->prepare("SELECT DISTINCT TABLE_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='$database'");
      }
	    $get_table->execute();
	    $result = $get_table->fetchAll();

	    $data = array();

      foreach($result as $row){
        $data[] = array( 'TABLE_NAME'=>$row['TABLE_NAME'] );
      }
	    echo json_encode($data);
      exit();
    }

    public function postTable()
    {
      $nama_table = $_POST['nama_table'];

      if (defined('DBDRIVER') && DBDRIVER == 'sqlite') {
        $get_table = $this->db()->pdo()->prepare("PRAGMA table_info(`$nama_table`)");
        $get_table->execute();
        $result = $get_table->fetchAll();

        $data = array();
        foreach($result as $row){
          $data[] = array( 'COLUMN_NAME'=>$row['name'] );
        }
      } else {
        $database = DBNAME;
        $get_table = $this->db()->pdo()->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$database' AND TABLE_NAME='$nama_table' ORDER BY ordinal_position ASC");
        $get_table->execute();
        $result = $get_table->fetchAll();

        $data = array();
        foreach($result as $row){
          $data[] = array( 'COLUMN_NAME'=>$row['COLUMN_NAME'] );
        }
      }
	    echo json_encode($data);
      exit();
    }    

    public function postTulisAdmin()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/".$_POST['filename'], 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }

    public function postTulisInfo()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/".$_POST['filename'], 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }

    public function postTulisView()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/")) {
          mkdir(MODULES."/".$_POST['modulename']."/view", 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/admin")) {
        mkdir(MODULES."/".$_POST['modulename']."/view/admin", 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/view/admin/manage.html", 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }

    public function postTulisDetail()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/")) {
          mkdir(MODULES."/".$_POST['modulename']."/view", 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/admin")) {
        mkdir(MODULES."/".$_POST['modulename']."/view/admin", 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/view/admin/detail.html", 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }    

    public function postTulisChart()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/")) {
          mkdir(MODULES."/".$_POST['modulename']."/view", 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/view/admin")) {
          mkdir(MODULES."/".$_POST['modulename']."/view/admin", 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/view/admin/chart.html", 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    } 

    public function postTulisJavascript()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/js/")) {
          mkdir(MODULES."/".$_POST['modulename']."/js", 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/js/admin")) {
        mkdir(MODULES."/".$_POST['modulename']."/js/admin", 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/js/admin/scripts.js", 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }

    public function postTulisStyle()
    {
      if (!is_dir(MODULES."/".$_POST['modulename'])) {
          mkdir(MODULES."/".$_POST['modulename'], 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/css/")) {
          mkdir(MODULES."/".$_POST['modulename']."/css", 0777);
      }
      if (!is_dir(MODULES."/".$_POST['modulename']."/css/admin")) {
        mkdir(MODULES."/".$_POST['modulename']."/css/admin", 0777);
      }
      $data = $_POST['content']; 
      $f = fopen(MODULES."/".$_POST['modulename']."/css/admin/styles.css", 'w+');
      fwrite($f, $data);
      fclose($f);
      exit();
    }

    public function getIcons(){
      $this->_addHeaderFiles();
      echo $this->draw('icons.html');
      exit();
    }

    /**
     * Daftar berkas template yang boleh diakses generator.
     * Whitelist mencegah path traversal lewat parameter "file".
     */
    private function templateFiles()
    {
      return ['javascript.tpl', 'Info.tpl', 'Admin.tpl', 'manage.tpl', 'detail.tpl', 'chart.tpl', 'style.tpl', 'snippets.tpl'];
    }

    /**
     * Ambil isi semua template generator sekaligus (JSON: nama_file => isi).
     */
    public function postAmbiltemplate()
    {
      $data = array();
      foreach ($this->templateFiles() as $file) {
        $path = MODULES.'/crud_generator/src/'.$file;
        $data[$file] = is_file($path) ? file_get_contents($path) : '';
      }
      echo json_encode($data);
      exit();
    }

    public function getJavascript()
    {
        header('Content-type: text/javascript');
        echo $this->draw(MODULES.'/crud_generator/js/admin/scripts.js');
        exit();
    }

    private function _addHeaderFiles()
    {
      $this->core->addJS(url('assets/jscripts/jqueryvalidation.js'));
      $this->core->addJS(url([ADMIN, 'crud_generator', 'javascript']), 'footer');
    }

}
