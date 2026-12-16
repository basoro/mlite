// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#form_berkasdigital").hide();
$("#form_assesment").hide();
$("#tampil_assesment").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/igd/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/igd/form?t=' + mlite.token);
  $("#bukaform").val("Tutup Form");
  $("#bukaform").attr("id", "tutupform");
});

// tombol tutup form diklik
$("#index").on('click', '#tutupform', function(){
  $("#form").hide();
  $("#tutupform").val("Buka Form");
  $("#tutupform").attr("id", "bukaform");
});

// tombol batal diklik
$("#form").on("click", "#batal", function(event){
  $("#pasien").hide();
  $('input:text[name=pasien]').val("");
  $('input:text[name=jk]').val("");
  $('input:text[name=stts_daftar]').val("");
  $('input:text[name=no_tlp]').val("");
  $('input:text[name=no_rawat]').removeAttr("disabled", true);
  $('input:text[name=no_reg]').removeAttr("disabled", true);
  bersih();
});

$("#form").on("click","#no_rawat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/maxid?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  
  $.post(url, {
    tgl_registrasi: tgl_registrasi
  } ,function(data) {
    $("#no_rawat").val(data);
  });
});

$("#form").on("click","#no_reg", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/maxantrian?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  var kd_poli = $('select[name=kd_poli]').val();

  $.post(url, {
    kd_poli: kd_poli,
    tgl_registrasi: tgl_registrasi
  } ,function(data) {
    $("#no_reg").val(data);
  });
});

$("#form").on("click", "#simpan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  var no_rawat = $('input:text[name=no_rawat]').val();
  var no_reg = $('input:text[name=no_reg]').val();
  var tgl_registrasi = $('#tgl_registrasi').val();
  var jam_reg = $('#jam_reg').val();
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();
  var kd_pj = $('select[name=kd_pj]').val();
  var stts_daftar = $('input:hidden[name=stts_daftar]').val();

  var url = baseURL + '/igd/save?t=' + mlite.token;

  if(no_rawat == '') {
    alert('Nomor rawat masih kosong!')
  }

  if(no_reg == '') {
    alert('Nomor antrian masih kosong!')
  }

  if(no_rkm_medis == '') {
    alert('Data pasien rawat masih kosong! Silahkan pilih pasien.')
  }
  if(!(stts_daftar == 'Baru' || stts_daftar == 'Lama' || stts_daftar == '-')) {
    bootbox.alert("Ada tagihan belum diselesaikan. Silahkan hubungi kasir atau admin!");
  } else {
    $.post(url,{
      no_rawat: no_rawat,
      no_reg: no_reg,
      tgl_registrasi: tgl_registrasi,
      jam_reg: jam_reg,
      no_rkm_medis: no_rkm_medis,
      kd_dokter: kd_dokter,
      kd_pj: kd_pj,
      stts_daftar: stts_daftar
    },function(data) {
      // console.log(data);
      if (typeof data === 'string') data = JSON.parse(data);
      var audio = new Audio('{?=url()?}/assets/sound/' + data.status + '.mp3');
      audio.play();
      if(data.status == 'success') {
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'igd'
          }
          ws.send(JSON.stringify(payload));
          // console.log(payload);
        } else {
          $("#display").show().load(baseURL + '/igd/display?t=' + mlite.token);
        }
        bersih();
        $("#status_pendaftaran").hide();
        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pendaftaran IGD telah disimpan!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }
      if(data.status == 'error') {
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Gagal menyimpan data pendaftaran IGD!<br>"+
        data.msg+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }
    }).fail(function(xhr) {
      // permintaan ditolak server (mis. CSRF 403) atau error jaringan
      var pesan = 'Data pendaftaran IGD gagal disimpan!';
      try {
        var res = JSON.parse(xhr.responseText);
        if (res && (res.message || res.msg)) { pesan = res.message || res.msg; }
      } catch (e) {}
      $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      $("<div>").text(pesan).html()+
      "</div>").show();
    });
  }
  event.preventDefault();
});

$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/igd/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'igd') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/igd/statusdaftar?t=' + mlite.token;

    $.post(url, {no_rawat: no_rawat} ,function(data) {
      $("#stts_daftar").html(data).show();
    });
  });
  {/if}
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/hapus?t=' + mlite.token;
  //var no_rawat = $(this).attr("data-no_rawat");
  var no_rawat = $('input:text[name=no_rawat]').val();

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        // sembunyikan form, tampilkan data yang sudah di perbaharui, tampilkan notif
        $("#display").load(baseURL + '/igd/display?t=' + mlite.token);
        bersih();
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pasien telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data pasien gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        $("<div>").text(pesan).html()+
        "</div>").show();
      });
    }
  });
});

$("#display").on("click", ".sep", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");
  var no_peserta = $(this).attr("data-no_peserta");

  var url = baseURL + '/vclaim/bynokartu/' + no_peserta + '/{?=date('Y-m-d')?}?t=' + mlite.token;

  $.get(url,function(data) {
    var data = JSON.parse(data);
    var json_obj = [data];
    if(!json_obj[0]) {
      alert('Koneksi ke server BPJS terputus. Silahkan ulangi lagi!');
    } else if(json_obj[0].metaData.code == 200) {
      $('.nama_peserta').text(json_obj[0].response.peserta.nama);
      $('#no_kartu_peserta').text(json_obj[0].response.peserta.noKartu);
      $('#no_mr_peserta').text(no_rkm_medis);
      $('#nik_peserta').text(json_obj[0].response.peserta.nik);
      $('#prov_umum_peserta').text(json_obj[0].response.peserta.provUmum.nmProvider);
      $('#tgl_lahir_peserta').text(json_obj[0].response.peserta.tglLahir);
      $('#status_peserta').text(json_obj[0].response.peserta.statusPeserta.keterangan);
      $('#jenis_peserta').text(json_obj[0].response.peserta.jenisPeserta.keterangan);
      $('.prolainis_peserta').text(json_obj[0].response.peserta.informasi.prolanisPRB);

      var jenis_kelamin = 'Laki-Laki';
      if(json_obj[0].response.peserta.sex == 'P') {
        var jenis_kelamin = 'Perempuan';
      }

      $('input:text[name=sep_jenis_kelamin_nama]').val(jenis_kelamin);
      $('input:text[name=sep_jenis_kelamin_kode]').val(json_obj[0].response.peserta.sex);
      $('input:text[name=sep_tanggal_lahir]').val(json_obj[0].response.peserta.tglLahir);
      $('input:text[name=sep_jenis_peserta]').val(json_obj[0].response.peserta.jenisPeserta.keterangan);
      $('input:text[name=sep_no_kartu]').val(json_obj[0].response.peserta.noKartu);
      $('input:text[name=sep_norm]').val(json_obj[0].response.peserta.mr.noMR);
      $('input:text[name=sep_eksekutif_kode]').val("0");
      $('input:text[name=sep_eksekutif_nama]').val("Tidak");
      $('input:text[name=sep_kunjungan_kode]').val("0");
      $('input:text[name=sep_kunjungan_nama]').val("Normal");
      $('input:text[name=sep_cob_kode]').val("0");
      $('input:text[name=sep_cob_nama]').val("Tidak");
      $('input:text[name=sep_katarak_kode]').val("0");
      $('input:text[name=sep_katarak_nama]').val("Tidak");
      $('input:text[name=sep_status_kecelakaan_kode]').val("0");
      $('input:text[name=sep_status_kecelakaan_nama]').val("Tidak");
      $('input:text[name=sep_penjamin_kecelakaan_kode]').val("0");
      $('input:text[name=sep_penjamin_kecelakaan_nama]').val("Tidak");
      $('input:text[name=sep_suplesi_kode]').val("0");
      $('input:text[name=sep_suplesi_nama]').val("Tidak");
      $('input:text[name=sep_kelas_kode]').val(json_obj[0].response.peserta.hakKelas.kode);
      $('input:text[name=sep_kelas_nama]').val(json_obj[0].response.peserta.hakKelas.keterangan);
      $('input:text[name=sep_nomor_telepon]').val(json_obj[0].response.peserta.mr.noTelepon);

    } else {
      alert(json_obj[0].metaData.message);
    }
  });

  $('input:text[name=sep_no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $('input:text[name=tgl_registrasi]').val(tgl_registrasi);
  $('input:text[name=nomor_asuransi]').val(no_peserta);
  $('input:text[name=no_kartu_pcare]').val(no_peserta);
  $('input:text[name=no_kartu_rs]').val(no_peserta);
  $("#display").hide();
  $("#form_rincian").hide();
  $("#form").hide();
  $("#notif").hide();
  $("#form_soap").hide();
  $("#form_sep").show();
  $("#bukaform").hide();
});


$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/igd/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/igd/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/igd/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'selesai';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/igd/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'lunas';

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa} ,function(data) {
  // tampilkan data
    $("#form").show();
    $("#display").html(data).show();
    $("#form_rincian").hide();
    $("#form_soap").hide();
    $("#form_sep").hide();
    $("#notif").hide();
    $("#rincian").hide();
    $("#sep").hide();
    $("#soap").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

//$("#display").on("click", ".soap", function(event){

// ketika tombol simpan diklik
$("#form_soap").on("click", "#simpan_soap", function(event){
  {if: !$cek_role}
    bootbox.alert({
        title: "Pemberitahuan penggunaan!",
        message: "Silahkan login dengan akun non administrator (akun yang berelasi dengan modul kepegawaian)!"
    });
  {else}
    var baseURL = mlite.url + '/' + mlite.admin;
    event.preventDefault();

    var no_rawat        = $('input:text[name=no_rawat]').val();
    var tgl_perawatan   = $('#soap_tgl_perawatan').val();
    var jam_rawat       = $('#soap_jam_rawat').val();
    var suhu_tubuh      = $('input:text[name=suhu_tubuh]').val();
    var tensi           = $('input:text[name=tensi]').val();
    var nadi            = $('input:text[name=nadi]').val();
    var respirasi       = $('input:text[name=respirasi]').val();
    var tinggi          = $('input:text[name=tinggi]').val();
    var berat           = $('input:text[name=berat]').val();
    var gcs             = $('input:text[name=gcs]').val();
    var kesadaran       = $('input:text[name=kesadaran]').val();
    var alergi          = $('input:text[name=alergi]').val();
    var alergi          = $('input:text[name=alergi]').val();
    var lingkar_perut   = $('input:text[name=lingkar_perut]').val();
    var keluhan         = $('textarea[name=keluhan]').val();
    var pemeriksaan     = $('textarea[name=pemeriksaan]').val();
    var penilaian       = $('textarea[name=penilaian]').val();
    var rtl             = $('textarea[name=rtl]').val();
    var instruksi       = $('textarea[name=instruksi]').val();
    var evaluasi        = $('textarea[name=evaluasi]').val();
    var spo2            = $('input:text[name=spo2]').val();

    var url = baseURL + '/igd/savesoap?t=' + mlite.token;
    var soapPayload = {no_rawat : no_rawat,
    tgl_perawatan: tgl_perawatan,
    jam_rawat: jam_rawat,
    suhu_tubuh : suhu_tubuh,
    tensi : tensi,
    nadi : nadi,
    respirasi : respirasi,
    tinggi : tinggi,
    berat : berat,
    gcs : gcs,
    kesadaran : kesadaran,
    alergi : alergi,
    lingkar_perut: lingkar_perut,
    keluhan : keluhan,
    pemeriksaan : pemeriksaan,
    penilaian : penilaian,
    rtl : rtl,
    instruksi : instruksi,
    evaluasi : evaluasi,
    spo2 : spo2
    };

    var afterSave = function(data) {
      // tampilkan data
      $("#display").hide();
      var url = baseURL + '/igd/soap?t=' + mlite.token;
      $.post(url, {no_rawat : no_rawat,
      }, function(data) {
        // tampilkan data
        $("#soap").html(data).show();
      });
      $('input:text[name=suhu_tubuh]').val("");
      $('input:text[name=tensi]').val("");
      $('input:text[name=nadi]').val("");
      $('input:text[name=respirasi]').val("");
      $('input:text[name=tinggi]').val("");
      $('input:text[name=berat]').val("");
      $('input:text[name=gcs]').val("");
      $('input:text[name=kesadaran]').val("");
      $('input:text[name=alergi]').val("");
      $('input:text[name=lingkar_perut]').val("");
      $('textarea[name=keluhan]').val("");
      $('textarea[name=pemeriksaan]').val("");
      $('textarea[name=penilaian]').val("");
      $('textarea[name=rtl]').val("");
      $('textarea[name=instruksi]').val("");
      $('textarea[name=evaluasi]').val("");
      $('input:text[name=spo2]').val("");
      $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
      $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
      $('input:text[name=jam_rawat]').val("{?=date('H:i:s')?}");
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data soap telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    };

    // RmeSoapRevision menangani koreksi (alasan wajib di luar masa tenggang)
    // dan masa tenggang 15 menit; tanpa helper tetap pakai jalur lama.
    if (window.RmeSoapRevision) {
      RmeSoapRevision.saveSoap('igd', url, soapPayload, afterSave);
    } else {
      $.post(url, soapPayload, afterSave);
    }
  {/if}
});

// ketika tombol hapus ditekan
$("#soap").on("click",".edit_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat        = $(this).attr("data-no_rawat");
  var tgl_perawatan   = $(this).attr("data-tgl_perawatan");
  var jam_rawat       = $(this).attr("data-jam_rawat");
  var suhu_tubuh      = $(this).attr("data-suhu_tubuh");
  var tensi           = $(this).attr("data-tensi");
  var nadi            = $(this).attr("data-nadi");
  var respirasi       = $(this).attr("data-respirasi");
  var tinggi          = $(this).attr("data-tinggi");
  var berat           = $(this).attr("data-berat");
  var gcs             = $(this).attr("data-gcs");
  var kesadaran       = $(this).attr("data-kesadaran");
  var alergi          = $(this).attr("data-alergi");
  var lingkar_perut   = $(this).attr("data-lingkar_perut");
  var keluhan         = $(this).attr("data-keluhan");
  var pemeriksaan     = $(this).attr("data-pemeriksaan");
  var penilaian       = $(this).attr("data-penilaian");
  var rtl             = $(this).attr("data-rtl");
  var instruksi       = $(this).attr("data-instruksi");
  var evaluasi        = $(this).attr("data-evaluasi");
  var spo2            = $(this).attr("data-spo2");

  $('input:text[name=tgl_perawatan]').val(tgl_perawatan);
  $('input:text[name=jam_rawat]').val(jam_rawat);
  $('input:text[name=suhu_tubuh]').val(suhu_tubuh);
  $('input:text[name=tensi]').val(tensi);
  $('input:text[name=nadi]').val(nadi);
  $('input:text[name=respirasi]').val(respirasi);
  $('input:text[name=tinggi]').val(tinggi);
  $('input:text[name=berat]').val(berat);
  $('input:text[name=gcs]').val(gcs);
  $('input:text[name=kesadaran]').val(kesadaran);
  $('input:text[name=alergi]').val(alergi);
  $('input:text[name=lingkar_perut]').val(lingkar_perut);
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);

});

$("#soap").on("click",".copy_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var suhu_tubuh      = $(this).attr("data-suhu_tubuh");
  var tensi           = $(this).attr("data-tensi");
  var nadi            = $(this).attr("data-nadi");
  var respirasi       = $(this).attr("data-respirasi");
  var tinggi          = $(this).attr("data-tinggi");
  var berat           = $(this).attr("data-berat");
  var gcs             = $(this).attr("data-gcs");
  var kesadaran       = $(this).attr("data-kesadaran");
  var alergi          = $(this).attr("data-alergi");
  var lingkar_perut   = $(this).attr("data-lingkar_perut");
  var keluhan         = $(this).attr("data-keluhan");
  var pemeriksaan     = $(this).attr("data-pemeriksaan");
  var penilaian       = $(this).attr("data-penilaian");
  var rtl             = $(this).attr("data-rtl");
  var instruksi       = $(this).attr("data-instruksi");
  var evaluasi        = $(this).attr("data-evaluasi");
  var spo2            = $(this).attr("data-spo2");

  $('input:text[name=suhu_tubuh]').val(suhu_tubuh);
  $('input:text[name=tensi]').val(tensi);
  $('input:text[name=nadi]').val(nadi);
  $('input:text[name=respirasi]').val(respirasi);
  $('input:text[name=tinggi]').val(tinggi);
  $('input:text[name=berat]').val(berat);
  $('input:text[name=gcs]').val(gcs);
  $('input:text[name=kesadaran]').val(kesadaran);
  $('input:text[name=alergi]').val(alergi);
  $('input:text[name=lingkar_perut]').val(lingkar_perut);
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);

  // Tandai mode koreksi (kunci tanggal/jam & tampilkan alasan bila perlu).
  if (window.RmeSoapRevision) {
    RmeSoapRevision.enterEdit($(this), 'igd');
  }

});

// ketika tombol hapus ditekan
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/hapussoap?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");

  // Batalkan sebagai VOID berjejak audit, bukan DELETE permanen.
  if (window.RmeSoapRevision) {
    var $voidBtn = $(this);
    RmeSoapRevision.voidSoap($voidBtn, 'igd', url, function() {
      $.post(baseURL + '/igd/soap?t=' + mlite.token, {no_rawat : no_rawat}, function(data) {
        $("#soap").html(data).show();
      });
      RmeSoapRevision.resetEdit(true);
    });
    return;
  }

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        var url = baseURL + '/igd/soap?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#soap").html(data).show();
        });
        $('input:text[name=suhu_tubuh]').val("");
        $('input:text[name=tensi]').val("");
        $('input:text[name=nadi]').val("");
        $('input:text[name=respirasi]').val("");
        $('input:text[name=tinggi]').val("");
        $('input:text[name=berat]').val("");
        $('input:text[name=gcs]').val("");
        $('input:text[name=kesadaran]').val("");
        $('input:text[name=alergi]').val("");
        $('input:text[name=lingkar_perut]').val("");
        $('textarea[name=keluhan]').val("");
        $('textarea[name=pemeriksaan]').val("");
        $('textarea[name=penilaian]').val("");
        $('textarea[name=rtl]').val("");
        $('textarea[name=instruksi]').val("");
        $('textarea[name=evaluasi]').val("");
        $('input:text[name=spo2]').val("");
        $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
        $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
        $('input:text[name=jam_rawat]').val("{?=date('H:i:s')?}");
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian riwayat telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian riwayat gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        $("<div>").text(pesan).html()+
        "</div>").show();
      });
    }
  });
});

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
});

// tombol batal diklik
$("#form_soap").on("click", "#selesai_soap", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form_assesment").hide();
  $("#tampil_assesment").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
  $("#assesment").hide();
});


$("#form_soap").on("click","#odontogram", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var id_pasien = $('input:text[name=no_rkm_medis]').val();
  var loadURL =  baseURL + '/igd/odontogram/' + id_pasien + '?t=' + mlite.token;

  var modal = $('#odontogramModal');
  var modalContent = $('#odontogramModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      modalContent.load(loadURL);
  }).modal();
  return false;
});

// Handler untuk tombol assessment - menggunakan modal seperti rawat_jalan
$("#form_soap").on("click",".assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();

  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/igd/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/igd/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Aksi form klinis tambahan disediakan modul lewat hook event (window.mliteFormHooks)
function openFormHook(hook, no_rawat) {
  var template = (window.mliteFormHooks || {})[hook];
  if (!template || !no_rawat) {
    return false;
  }
  window.open(template.replace('__NO_RAWAT__', encodeURIComponent(no_rawat)), '_blank');
  return false;
}

$("#form_soap").on("click", "[data-form-hook]", function (event) {
  event.preventDefault();
  return openFormHook($(this).attr('data-form-hook'), $('input:text[name=no_rawat]').val());
});

// Handler untuk assessment di display juga
$("#display").on("click",".assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");

  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/igd/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/igd/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// ketika baris data diklik
//$("#display").on("click", ".layanan_obat", function(event){

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/igd/layanan?t=' + mlite.token;
  var layanan = $('input:text[name=layanan]').val();

  if(layanan!="") {
      $.post(url, {layanan: layanan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#layanan").html(data).show();
        $("#obat").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('input:text[name=obat]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/igd/obat?t=' + mlite.token;
  var obat = $('input:text[name=obat]').val();

  if(obat!="") {
      $.post(url, {obat: obat} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#obat").html(data).show();
        $("#layanan").hide();
      });
  }

});
// end pencarian

// ketika baris data diklik
$("#layanan").on("click", ".pilih_layanan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var nm_perawatan = $(this).attr("data-nm_perawatan");
  var biaya = $(this).attr("data-biaya");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_jenis_prw);
  $('input:text[name=nm_perawatan]').val(nm_perawatan);
  $('input:text[name=biaya]').val(biaya);
  $('input:hidden[name=kat]').val(kat);

  $("#layanan").hide();
  $('#provider').show();
  $('#aturan_pakai').hide();
});

// ketika baris data diklik
$("#obat").on("click", ".pilih_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kode_brng = $(this).attr("data-kode_brng");
  var nama_brng = $(this).attr("data-nama_brng");
  var biaya = $(this).attr("data-dasar");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kode_brng);
  $('input:text[name=nm_perawatan]').val(nama_brng);
  $('input:text[name=biaya]').val(biaya);
  $('input:hidden[name=kat]').val(kat);

  /*$('#jumlah_jual').val(1);
  var jumlah_jual  = $('input:text[name=jumlah_jual]').val();

  $('#jumlah_jual').removeAttr("disabled");
  $('#potongan').removeAttr("disabled");
  $('#jumlah_jual').focus();

  var total = (Number(harga)) * (Number(jumlah_jual));
  $('input:text[name=total]').val(total);*/

  $('#obat').hide();
  $('#aturan_pakai').show();
  $('#rawat_jl_dr').show();
});

// ketika tombol simpan diklik
$("#form_rincian").on("click", "#simpan_rincian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat        = $('input:text[name=no_rawat]').val();
  var kd_jenis_prw 	  = $('input:hidden[name=kd_jenis_prw]').val();
  var provider        = $('select[name=provider]').val();
  var kode_provider   = $('input:text[name=kode_provider]').val();
  var kode_provider2   = $('input:text[name=kode_provider2]').val();
  var tgl_perawatan   = $('input:text[name=tgl_perawatan]').val();
  var jam_rawat       = $('input:text[name=jam_rawat]').val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var jml_tindakan    = $('input:text[name=jml_tindakan]').val();

  var url = baseURL + '/igd/savedetail?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  kd_jenis_prw   : kd_jenis_prw,
  provider       : provider,
  kode_provider  : kode_provider,
  kode_provider2 : kode_provider2,
  tgl_perawatan  : tgl_perawatan,
  jam_rawat      : jam_rawat,
  biaya          : biaya,
  aturan_pakai   : aturan_pakai,
  kat            : kat,
  jml            : jml, 
  jml_tindakan   : jml_tindakan
  }, function(data) {

    // server mengirim HTML alert ketika penyimpanan gagal (status tetap 200)
    if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
      $('#notif').html(data).show();
      return;
    }

    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/igd/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/dokter_ralan/cekwaktu?t=' + mlite.token, {
    } ,function(data) {
      $("#form_rincian #rincian_jam_reg").val(data);
      $('input:text[name=jam_rawat]').last().val(data).focus();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=jam_rawat]').last().val("");
    $('input:text[name=jml_tindakan]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  }).fail(function(xhr) {
    // permintaan ditolak server (mis. CSRF 403) atau error jaringan
    var pesan = 'Data rincian gagal disimpan!';
    try {
      var res = JSON.parse(xhr.responseText);
      if (res && res.message) { pesan = res.message; }
    } catch (e) {}
    $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    $("<div>").text(pesan).html()+
    "</div>").show();
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_detail", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/hapusdetail?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");
  var provider = $(this).attr("data-provider");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw,
        tgl_perawatan: tgl_perawatan,
        jam_rawat: jam_rawat,
        provider: provider
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        var url = baseURL + '/igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian IGD gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        $("<div>").text(pesan).html()+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/hapusresep?t=' + mlite.token;
  var no_resep = $(this).attr("data-no_resep");
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_peresepan = $(this).attr("data-tgl_peresepan");
  var jam_peresepan = $(this).attr("data-jam_peresepan");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_resep: no_resep,
        no_rawat: no_rawat,
        tgl_peresepan: tgl_peresepan,
        jam_peresepan: jam_peresepan
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        var url = baseURL + '/igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "e-Resep telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'e-Resep gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        $("<div>").text(pesan).html()+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_dokter", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/igd/hapusresep?t=' + mlite.token;
  var no_resep = $(this).attr("data-no_resep");
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_resep: no_resep,
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        var url = baseURL + '/igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Obat pada e-Resep telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Obat pada e-Resep gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        $("<div>").text(pesan).html()+
        "</div>").show();
      });
    }
  });
});

function bersih(){
  $('input:text[name=no_rawat]').val("");
  $('input:text[name=no_rkm_medis]').val("");
  $('input:text[name=nm_pasien]').val("");
  $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
  $('input:text[name=tgl_lahir]').val("");
  $('input:text[name=jenis_kelamin]').val("");
  $('input:text[name=alamat]').val("");
  $('input:text[name=telepon]').val("");
  $('input:text[name=pekerjaan]').val("");
  $('input:text[name=layanan]').val("");
  $('input:text[name=obat]').val("");
  $('input:text[name=nama_jenis]').val("");
  $('input:text[name=jumlah_jual]').attr("disabled", true);
  $('input:text[name=potongan]').attr("disabled", true);
  $('input:text[name=harga_jual]').val("");
  $('input:text[name=total]').val("");
  $('input:text[name=no_reg]').val("");
}

$(document).click(function (event) {
    $('.dropdown-menu[data-parent]').hide();
});
$(document).on('click', '.table-responsive [data-toggle="dropdown"]', function () {
    if ($('body').hasClass('modal-open')) {
        throw new Error("This solution is not working inside a responsive table inside a modal, you need to find out a way to calculate the modal Z-index and add it to the element")
        return true;
    }

    $buttonGroup = $(this).parent();
    if (!$buttonGroup.attr('data-attachedUl')) {
        var ts = +new Date;
        $ul = $(this).siblings('ul');
        $ul.attr('data-parent', ts);
        $buttonGroup.attr('data-attachedUl', ts);
        $(window).resize(function () {
            $ul.css('display', 'none').data('top');
        });
    } else {
        $ul = $('[data-parent=' + $buttonGroup.attr('data-attachedUl') + ']');
    }
    if (!$buttonGroup.hasClass('open')) {
        $ul.css('display', 'none');
        return;
    }
    dropDownFixPosition($(this).parent(), $ul);
    function dropDownFixPosition(button, dropdown) {
        var dropDownTop = button.offset().top + button.outerHeight();
        dropdown.css('top', dropDownTop-60 + "px");
        dropdown.css('left', button.offset().left+7 + "px");
        dropdown.css('position', "absolute");

        dropdown.css('width', dropdown.width());
        dropdown.css('heigt', dropdown.height());
        dropdown.css('display', 'block');
        dropdown.appendTo('body');
    }
});

$('body').on('hidden.bs.modal', '.modal', function () {
    $(this).removeData('bs.modal');
});

$("#form").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

$("#form_berkasdigital").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_berkasdigital #jam_reg").val(data);
    });
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#jam_rawat").val(data);
    });
});

// ===== TRIASE IGD HANDLERS =====

// Handler untuk tombol Triase IGD
$("#display").on("click", 'a[href="#triase_igd"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  // console.log('Triase');
  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");

  $("#display").hide();
  $("#form").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form_assesment").hide();
  $("#notif").hide();
  
  // Hide button Periode Rawat saat triase terbuka
  $('.btn-group.pull-right').hide();
  // console.log('Button Periode Rawat hidden');

  var url = baseURL + '/igd/triase_igd?t=' + mlite.token;
  $.post(url, {
    no_rawat: no_rawat,
    no_rkm_medis: no_rkm_medis,
    nm_pasien: nm_pasien,
    tgl_registrasi: tgl_registrasi
  }, function(data) {
    $("#triase_igd").html(data).show();
  });
});

// Handler untuk tombol kembali dari triase
$(document).on("click", "#btn_kembali_triase", function(event){
  event.preventDefault();
  // console.log('Kembali dari triase ke form');
  $("#triase_igd").hide();
  $("#display").show();
  $("#form").show();
  
  // Show button Periode Rawat saat kembali dari triase
  $('.btn-group.pull-right').show();
  // console.log('Button Periode Rawat shown');
});

// Handler untuk form submit triase IGD
$(document).on("submit", "#form_triase_igd", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  
  // Validasi form
  var required_fields = ['tgl_triase', 'petugas_id', 'kesadaran_triase', 'airway', 'breathing', 'circulation', 'kategori'];
  var is_valid = true;
  var error_msg = [];
  
  $.each(required_fields, function(index, field) {
    var value = $('input[name="' + field + '"], select[name="' + field + '"]').val();
    if(!value || value.trim() === '') {
      is_valid = false;
      var label = $('label[for="' + field + '"], label').filter(function() {
        return $(this).attr('class') && $(this).attr('class').indexOf('control-label') > -1 && 
               $(this).closest('.form-group').find('[name="' + field + '"]').length > 0;
      }).text().replace('*', '').trim();
      if(!label) label = field;
      error_msg.push(label + ' harus diisi');
    }
  });
  
  if(!is_valid) {
    bootbox.alert({
      title: 'Validasi Error',
      message: error_msg.join('<br>'),
      className: 'bootbox-error'
    });
    return false;
  }
  
  var formData = $(this).serialize();
  var url = baseURL + '/igd/triaseigdsave?t=' + mlite.token;
  
  // Disable tombol submit
  $('#btn_simpan_triase').prop('disabled', true).text('Menyimpan...');
  
  $.post(url, formData, function(data) {
    // Log raw response for debugging
    // console.log('Raw server response:', data);
        // console.log('Response type:', typeof data);
        // console.log('Response length:', data ? data.length : 'null');
    
    try {
      var response = JSON.parse(data);
      var audio = new Audio('{?=url()?}/assets/sound/' + response.status + '.mp3');
      audio.play();
      
      if(response.status == 'success') {
        bootbox.alert({
          title: 'Sukses',
          message: response.msg,
          className: 'bootbox-success',
          callback: function() {
            // Kembali ke display
            $("#triase_igd").hide();
            $("#display").show();
            $("#form").show();
            
            // Show button Periode Rawat setelah simpan triase
            $('.btn-group.pull-right').show();
            // console.log('Button Periode Rawat shown after save');
            
            // Refresh display jika ada websocket
            if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
              let payload = {
                'action': 'simpan',
                'modul': 'igd'
              }
              ws.send(JSON.stringify(payload));
            } else {
              $("#display").load(baseURL + '/igd/display?t=' + mlite.token);
            }
          }
        });
      } else {
        bootbox.alert({
          title: 'Error',
          message: response.msg || 'Terjadi kesalahan saat menyimpan data',
          className: 'bootbox-error'
        });
      }
    } catch(e) {
      console.error('Error parsing response:', e);
      console.error('Raw response that failed to parse:', data);
      console.error('First 500 chars of response:', data ? data.substring(0, 500) : 'null');
      
      // Check if response looks like HTML error page
      if(data && data.trim().startsWith('<')) {
        console.error('Server returned HTML instead of JSON - likely a PHP error or routing issue');
        bootbox.alert({
          title: 'Server Error',
          message: 'Server mengembalikan error page HTML. Periksa log server untuk detail error.',
          className: 'bootbox-error'
        });
      } else {
        bootbox.alert({
          title: 'Error',
          message: 'Terjadi kesalahan sistem - response tidak valid',
          className: 'bootbox-error'
        });
      }
    }
  }).fail(function(xhr, status, error) {
    console.error('AJAX Error:', error);
    console.error('XHR Status:', xhr.status);
    console.error('XHR Response Text:', xhr.responseText);
    console.error('Status Text:', status);
    
    bootbox.alert({
      title: 'Error',
      message: 'Gagal menghubungi server: ' + error + ' (Status: ' + xhr.status + ')',
      className: 'bootbox-error'
    });
  }).always(function() {
    // Re-enable tombol submit
    $('#btn_simpan_triase').prop('disabled', false).text('Simpan Triase');
  });
});

// Handler untuk auto-calculate GCS total
$(document).on('change', 'select[name="gcs_e"], select[name="gcs_v"], select[name="gcs_m"]', function() {
  var gcs_e = parseInt($('select[name="gcs_e"]').val()) || 0;
  var gcs_v = parseInt($('select[name="gcs_v"]').val()) || 0;
  var gcs_m = parseInt($('select[name="gcs_m"]').val()) || 0;
  var total = gcs_e + gcs_v + gcs_m;
  $('#total_gcs').val(total > 0 ? total : '');
});

// Handler untuk validasi input numerik
$(document).on('input', 'input[name="nadi"], input[name="respirasi"], input[name="spo2"]', function() {
  var value = parseInt($(this).val());
  var min = parseInt($(this).attr('min'));
  var max = parseInt($(this).attr('max'));
  
  if(value < min) {
    $(this).val(min);
  } else if(value > max) {
    $(this).val(max);
  }
});

// Handler untuk format tekanan darah
$(document).on('blur', 'input[name="tekanan_darah"]', function() {
  var value = $(this).val();
  if(value && !value.includes('/')) {
    // Jika hanya angka, tambahkan format default
    if(/^\d+$/.test(value)) {
      $(this).val(value + '/80');
    }
  }
});

{if: $mlite.websocket == 'ya'}

  {if: $mlite.websocket_proxy != ''}
    var URL_WEBSOCKET = "{$mlite.websocket_proxy}";
  {else}
    var URL_WEBSOCKET = "wss://<?php echo $_SERVER['HTTP_HOST'] ?>:3892";
  {/if}

  var ws;
  var baseURL = mlite.url + '/' + mlite.admin;

  function koneksiWebsocket() {
    ws = new WebSocket(URL_WEBSOCKET);
    ws.onmessage = ws_onmessage;

    ws.onclose = function(){
      // Jika terputus dari websocket server, maka mencoba terhubung kembali
      // tiap 5 detik; onmessage dan onclose ikut terpasang ulang pada
      // koneksi yang baru sehingga update tetap berjalan setelah reconnect.
      setTimeout(koneksiWebsocket, 5000);
    };
  }

  var ws_onmessage = function(response){
    try{
      output = JSON.parse(response.data);
      if(output['action'] == 'simpan'){
        if(output['modul'] == 'igd'){
          $("#igd #display").show().load(baseURL + '/igd/display?t=' + mlite.token);
        }
      }
    }catch(e){
      // console.log(e);
    }
  }
  
  
  koneksiWebsocket();

{/if}

// Buka data pasien otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'igd') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  var baseURL = mlite.url + '/' + mlite.admin;

  $.post(baseURL + '/igd/form?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#form').html(data).show();
    $.post(baseURL + '/igd/statusdaftar?t=' + mlite.token, {no_rawat: noRawat}, function (status) {
      $('#stts_daftar').html(status).show();
    });
  });
});
{/if}

// Tanda tangan elektronik (TTE) catatan SOAP dari riwayat CPPT.
$(document).on('click', '.btn-tte', function(e) {
  e.preventDefault();
  var $btn = $(this);
  var ref_type = $btn.attr('data-ref_type');
  var ref_id = $btn.attr('data-ref_id');
  var signer_name = $btn.attr('data-signer_name');
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/esignature/saveSignature?t=' + mlite.token;

  if ($('#tte-modal-style').length === 0) {
    $('head').append('<style id="tte-modal-style">'+
      '.modal-tte-center { display: flex !important; align-items: center; justify-content: center; background: rgba(0,0,0,0.5); }' +
      '.modal-tte-center .modal-dialog { margin: auto; width: 400px; max-width: 90vw; }' +
      '.modal-tte-center .modal-content { border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); border: none; }' +
      '.modal-tte-center .modal-header { border-bottom: none; padding-top: 20px; }' +
      '.modal-tte-center .modal-footer { border-top: none; background: #f8f9fa; border-radius: 0 0 12px 12px; padding: 15px 20px; }' +
      '.modal-tte-center .btn-tte-confirm { background: #3498db; color: white; border: none; padding: 8px 20px; border-radius: 20px; font-weight: bold; width: 100%; transition: all 0.3s; }' +
      '.modal-tte-center .btn-tte-confirm:hover { background: #2980b9; }' +
      '.modal-tte-center .btn-tte-cancel { color: #888; background: transparent; border: none; font-weight: bold; padding: 8px; width: 100%; margin-top: 5px; }' +
      '.modal-tte-center .btn-tte-cancel:hover { color: #555; }' +
    '</style>');
  }

  var formHtml = '<div class="text-center" style="padding: 10px;">' +
    '<i class="fa fa-lock fa-4x" style="margin-bottom: 20px; color: #3498db;"></i>' +
    '<h4 style="margin-bottom: 15px; color: #333; font-weight: bold;">Tanda Tangan Elektronik</h4>' +
    '<p class="text-muted" style="margin-bottom: 25px; font-size: 14px;">Masukkan passphrase TTE akun Anda untuk memverifikasi catatan ini.<br><strong style="color: #e74c3c;">Pastikan isian data telah benar dan sesuai.</strong></p>' +
    '<div class="form-group">' +
      '<input type="password" id="tte-passphrase-input" class="form-control text-center" placeholder="Passphrase" style="font-size: 18px; letter-spacing: 2px; padding: 20px 15px; border-radius: 8px; border: 2px solid #ddd; outline: none; box-shadow: none;">' +
    '</div>' +
  '</div>';

  var dialog = bootbox.dialog({
    message: formHtml,
    className: 'modal-tte-center',
    closeButton: false,
    buttons: {
      confirm: {
        label: 'VERIFIKASI SEKARANG',
        className: 'btn-tte-confirm',
        callback: function() {
          var passphrase = $('#tte-passphrase-input').val();
          if (passphrase === '') {
            $('#tte-passphrase-input').css('border-color', '#e74c3c');
            return false;
          }

          var processingDialog = bootbox.dialog({
            message: '<p class="text-center mb-0" style="padding: 20px;"><i class="fa fa-spin fa-spinner fa-2x" style="margin-bottom:10px;color:#3498db;"></i><br>Sedang memverifikasi...</p>',
            closeButton: false,
            className: 'modal-tte-center'
          });

          $.post(url, {
            ref_type: ref_type,
            ref_id: ref_id,
            signer_name: signer_name,
            passphrase: passphrase
          }, function(response) {
            processingDialog.modal('hide');
            var res = {};
            try {
              res = typeof response === 'object' ? response : JSON.parse(response);
            } catch (err) {
              bootbox.alert({
                message: 'Gagal: ' + (typeof response === 'string' ? response : 'Respon server tidak dikenali.'),
                className: 'modal-tte-center'
              });
              return;
            }
            if (res.status == 'success') {
              bootbox.alert({
                message: 'Tanda tangan elektronik berhasil disimpan.',
                className: 'modal-tte-center'
              });
              var container = $('#sign_container_' + ref_id);
              if (container.length) {
                container.closest('.app-cppt-card, .app-soap-entry, tr').find('.app-soap-tte-warn-badge').remove();
                var verifyUrl = mlite.url + '/esignature/verify/' + res.hash;
                var qrClass = 'qr_' + String(res.hash).substring(0, 8);
                container.html(
                  '<a href="' + verifyUrl + '" target="_blank" class="app-cppt-qr-card">' +
                  '<div class="' + qrClass + ' app-cppt-qr"></div>' +
                  '<div class="app-cppt-qr-meta">' +
                  '<span class="app-cppt-qr-ok"><i class="fa fa-check-circle"></i> Terverifikasi TTE</span>' +
                  '<span class="app-cppt-qr-sub">Klik QR untuk cek validitas</span>' +
                  '</div>' +
                  '</a>'
                );
                $('.' + qrClass).qrcode({
                  width: 76,
                  height: 76,
                  text: verifyUrl
                });
              } else {
                $('<div>').addClass('hidden').text('');
              }
            } else {
              bootbox.alert({
                message: 'Gagal: ' + (res.message || 'Passphrase tidak valid.'),
                className: 'modal-tte-center'
              });
            }
          }).fail(function(xhr) {
            processingDialog.modal('hide');
            var res = {};
            try { res = JSON.parse(xhr.responseText || '{}'); } catch (err) {}
            bootbox.alert({
              message: 'Gagal: ' + (res.message || 'Terjadi kesalahan pada server.'),
              className: 'modal-tte-center'
            });
          });
        }
      },
      cancel: {
        label: 'Batal',
        className: 'btn-tte-cancel',
        callback: function() {}
      }
    }
  });

  dialog.on('shown.bs.modal', function() {
    $('#tte-passphrase-input').focus();
    $('#tte-passphrase-input').on('keypress', function(ev) {
      if (ev.which === 13) {
        ev.preventDefault();
        $('.btn-tte-confirm').click();
      }
    });
  });
});
