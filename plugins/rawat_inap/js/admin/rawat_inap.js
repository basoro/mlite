// Global variable untuk chart
var vitalSignsChart = null;

// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#form_berkasdigital").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$("#tanggal_keluar").hide();
$("#diagnosa_keluar").hide();
$("#form_kontrol").hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/rawat_inap/form?t=' + mlite.token);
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

// tombol  diklik
$("#form").on("click", "#simpan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var kd_kamar = $('select[name=kd_kamar]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();
  var tgl_masuk = $('#tgl_masuk').val();
  var jam_masuk = $('#jam_masuk').val();
  var lama = $('input:text[name=lama]').val();
  var diagnosa_awal = $('input:text[name=diagnosa_awal]').val();

  var url = baseURL + '/rawat_inap/save?t=' + mlite.token;

  if(kd_kamar == '' || diagnosa_awal == '' || tgl_masuk == ''|| jam_masuk == ''|| lama == '') {
    bootbox.alert("Isian ada yang kosong!");
  } else {
    $.post(url,{
      no_rawat: no_rawat,
      kd_kamar: kd_kamar,
      kd_dokter: kd_dokter,
      tgl_masuk: tgl_masuk,
      jam_masuk: jam_masuk,
      lama: lama,
      diagnosa_awal: diagnosa_awal
    } ,function(data) {
      var res = data;
      try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
      if (res && (res.status == 'success' || res.status == 'error')) {
        var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
        audio.play();
      }
      if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
        let payload = {
            'action' : 'simpan',
            'modul' : 'rawat_inap'
        }
        ws.send(JSON.stringify(payload));
      } else {
        $("#display").show().load(baseURL + '/rawat_inap/display?t=' + mlite.token);
      }
      bersih();
      $("#status_pendaftaran").hide();
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data pasien telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    });
  }
});

// tombol  diklik
$("#form").on("click", "#simpan_keluar", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var kd_kamar = $('select[name=kd_kamar]').val();
  var tgl_keluar = $('#tgl_keluar').val();
  var jam_keluar = $('#jam_keluar').val();
  var lama = $('input:text[name=lama]').val();
  var diagnosa_akhir = $('input:text[name=diagnosa_akhir]').val();
  var stts_pulang = $('select[name=stts_pulang]').val();
  var kd_pj = $('select[name=kd_pj]').val();

  var url = baseURL + '/rawat_inap/savekeluar?t=' + mlite.token;

  if(stts_pulang == '' || diagnosa_akhir == '' || tgl_keluar == ''|| jam_keluar == ''|| lama == '') {
    bootbox.alert("Isian ada yang kosong!");
  } else {
    $.post(url,{
      no_rawat: no_rawat,
      kd_kamar: kd_kamar,
      tgl_keluar: tgl_keluar,
      jam_keluar: jam_keluar,
      lama: lama,
      diagnosa_akhir: diagnosa_akhir,
      stts_pulang: stts_pulang,
      kd_pj: kd_pj
    } ,function(data) {
      var res = data;
      try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
      if (res && (res.status == 'success' || res.status == 'error')) {
        var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
        audio.play();
      }
      if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
        let payload = {
            'action' : 'simpan',
            'modul' : 'rawat_inap'
        }
        ws.send(JSON.stringify(payload));
      } else {
        $("#display").show().load(baseURL + '/rawat_inap/display?t=' + mlite.token);
      }
      bersih();
      $("#status_pendaftaran").hide();
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data pasien telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    });
  }
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'rawat_inap') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_inap/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    $("#stts_daftar").hide();
    $("#cari_pasien").hide();
    $("#tanggal_keluar").show();
    $("#diagnosa_masuk").hide();
    $("#diagnosa_keluar").show();
    //var url    				= baseURL + '/rawat_inap/statusdaftar?t=' + mlite.token;

    //$.post(url, {no_rawat: no_rawat} ,function(data) {
    //  $("#stts_daftar").html(data).show();
    //});
    {/if}
  });
});

// ketika baris data diklik
$("#display").on("click", ".set_dpjp___", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_inap/setdpjp?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_dokter = 'D0000063';

  $.post(url, {no_rawat: no_rawat, kd_dokter: kd_dokter} ,function(data) {
    // tampilkan data
    $("#display").show().load(baseURL + '/rawat_inap/display?t=' + mlite.token);
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_inap/hapus?t=' + mlite.token;
  //var no_rawat = $(this).attr("data-no_rawat");
  var no_rawat = $('input:text[name=no_rawat]').val();
  var tgl_masuk = $('input:text[name=tgl_masuk]').val();
  var jam_masuk = $('input:text[name=jam_masuk]').val();

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_masuk: tgl_masuk,
        jam_masuk: jam_masuk
      } ,function(data) {
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'rawat_inap'
          }
          ws.send(JSON.stringify(payload));
        } else {
          // sembunyikan form, tampilkan data yang sudah di perbaharui, tampilkan notif
          $("#display").load(baseURL + '/rawat_inap/display?t=' + mlite.token);
        }
        bersih();
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pasien telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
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


$('#manage').on('click', '#submit_periode_rawat_inap', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_inap/display?t=' + mlite.token;
  var periode_rawat_inap  = $('input:text[name=periode_rawat_inap]').val();
  var periode_rawat_inap_akhir  = $('input:text[name=periode_rawat_inap_akhir]').val();
  var status_pulang = 'all';

  if(periode_rawat_inap == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_inap_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_inap: periode_rawat_inap, periode_rawat_inap_akhir: periode_rawat_inap_akhir, status_pulang: status_pulang} ,function(data) {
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
    $('.periode_rawat_inap').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#masuk_periode_rawat_inap', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_inap/display?t=' + mlite.token;
  var periode_rawat_inap  = $('input:text[name=periode_rawat_inap]').val();
  var periode_rawat_inap_akhir  = $('input:text[name=periode_rawat_inap_akhir]').val();
  var status_pulang = 'masuk';

  if(periode_rawat_inap == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_inap_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_inap: periode_rawat_inap, periode_rawat_inap_akhir: periode_rawat_inap_akhir, status_pulang: status_pulang} ,function(data) {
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
    $('.periode_rawat_inap').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#pulang_periode_rawat_inap', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_inap/display?t=' + mlite.token;
  var periode_rawat_inap  = $('input:text[name=periode_rawat_inap]').val();
  var periode_rawat_inap_akhir  = $('input:text[name=periode_rawat_inap_akhir]').val();
  var status_pulang = 'pulang';

  if(periode_rawat_inap == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_inap_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_inap: periode_rawat_inap, periode_rawat_inap_akhir: periode_rawat_inap_akhir, status_pulang: status_pulang} ,function(data) {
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
    $('.periode_rawat_inap').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#lunas_periode_rawat_inap', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_inap/display?t=' + mlite.token;
  var periode_rawat_inap  = $('input:text[name=periode_rawat_inap]').val();
  var periode_rawat_inap_akhir  = $('input:text[name=periode_rawat_inap_akhir]').val();
  var status_periksa = 'lunas';
  var status_pulang = '-';

  if(periode_rawat_inap == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_inap_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_inap: periode_rawat_inap, periode_rawat_inap_akhir: periode_rawat_inap_akhir, status_periksa: status_periksa, status_pulang: status_pulang} ,function(data) {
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
    $('.periode_rawat_inap').datetimepicker('remove');
  });

  event.stopPropagation();

});

//$("#display").on("click", ".soap", function(event){

// Handler untuk copy data SOAP sebagai fallback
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
  var stts_daftar = $(this).attr("data-stts_daftar") || '';
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli") || '';
  $('input[name=stts_daftar]').prop('checked', false);
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  $('input[name=kasus_poli]').prop('checked', false);
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }
});

// Handler untuk edit data SOAP
$("#soap").on("click",".edit_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat        = $(this).attr("data-no_rawat");
  var tgl_perawatan   = $(this).attr("data-tgl_perawatan");
  var jam_rawat       = $(this).attr("data-jam_rawat");
  // Tandai mode koreksi (kunci tanggal/jam & tampilkan alasan bila perlu).
  if (window.RmeSoapRevision) {
    RmeSoapRevision.enterEdit($(this), 'rawat_inap');
  }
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
  var stts_daftar = $(this).attr("data-stts_daftar") || '';
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli") || '';
  $('input[name=stts_daftar]').prop('checked', false);
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  $('input[name=kasus_poli]').prop('checked', false);
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }
});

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
    var keluhan         = $('textarea[name=keluhan]').val();
    var pemeriksaan     = $('textarea[name=pemeriksaan]').val();
    var penilaian       = $('textarea[name=penilaian]').val();
    var rtl             = $('textarea[name=rtl]').val();
    var instruksi       = $('textarea[name=instruksi]').val();
    var evaluasi        = $('textarea[name=evaluasi]').val();
    var spo2            = $('input:text[name=spo2]').val();
    var stts_daftar     = $('input[name=stts_daftar]:checked').val() || '';
    var kasus_poli      = $('input[name=kasus_poli]:checked').val() || $('input[name=status_poli]:checked').val() || '';

    var url = baseURL + '/rawat_inap/savesoap?t=' + mlite.token;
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
    keluhan : keluhan,
    pemeriksaan : pemeriksaan,
    alergi : alergi,
    penilaian : penilaian,
    rtl : rtl,
    instruksi : instruksi,
    evaluasi : evaluasi,
    spo2 : spo2,
    stts_daftar : stts_daftar,
    kasus_poli : kasus_poli
    };

    var afterSave = function(data) {
      console.log(data);
      // tampilkan data
      $("#display").hide();
      var url = baseURL + '/rawat_inap/soap?t=' + mlite.token;
      $.post(url, {no_rawat : no_rawat,
      }, function(data) {
        // tampilkan data
        $("#soap").html(data).show();
        // Update vital signs chart
        if (typeof updateVitalSignsChart === 'function') {
          updateVitalSignsChart();
        }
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

    if (window.RmeSoapRevision) {
      RmeSoapRevision.saveSoap('rawat_inap', url, soapPayload, afterSave);
    } else {
      $.post(url, soapPayload, afterSave);
    }
  {/if}
});

// ketika tombol hapus ditekan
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
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);
  var stts_daftar = $(this).attr("data-stts_daftar") || '';
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli") || '';
  $('input[name=stts_daftar]').prop('checked', false);
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  $('input[name=kasus_poli]').prop('checked', false);
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }

});

$("#soap").on("click",".edit_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat        = $(this).attr("data-no_rawat");
  var tgl_perawatan   = $(this).attr("data-tgl_perawatan");
  var jam_rawat       = $(this).attr("data-jam_rawat");
  // Tandai mode koreksi (kunci tanggal/jam & tampilkan alasan bila perlu).
  if (window.RmeSoapRevision) {
    RmeSoapRevision.enterEdit($(this), 'rawat_inap');
  }
  var suhu_tubuh      = $(this).attr("data-suhu_tubuh");
  var tensi           = $(this).attr("data-tensi");
  var nadi            = $(this).attr("data-nadi");
  var respirasi       = $(this).attr("data-respirasi");
  var tinggi          = $(this).attr("data-tinggi");
  var berat           = $(this).attr("data-berat");
  var gcs             = $(this).attr("data-gcs");
  var kesadaran       = $(this).attr("data-kesadaran");
  var alergi          = $(this).attr("data-alergi");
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
  $('textarea[name=keluhan]').val(keluhan);
  $('textarea[name=pemeriksaan]').val(pemeriksaan);
  $('textarea[name=penilaian]').val(penilaian);
  $('textarea[name=rtl]').val(rtl);
  $('textarea[name=instruksi]').val(instruksi);
  $('textarea[name=evaluasi]').val(evaluasi);
  $('input:text[name=spo2]').val(spo2);
  var stts_daftar = $(this).attr("data-stts_daftar") || '';
  var kasus_poli = $(this).attr("data-kasus_poli") || $(this).attr("data-status_poli") || '';
  $('input[name=stts_daftar]').prop('checked', false);
  if (stts_daftar) {
    $('input[name=stts_daftar][value="' + stts_daftar + '"]').prop('checked', true);
  }
  $('input[name=kasus_poli]').prop('checked', false);
  if (kasus_poli) {
    $('input[name=kasus_poli][value="' + kasus_poli + '"]').prop('checked', true);
    $('input[name=status_poli][value="' + kasus_poli + '"]').prop('checked', true);
  }

});

// ketika tombol hapus ditekan
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_inap/hapussoap?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");

  // Batalkan sebagai VOID berjejak audit, bukan DELETE permanen.
  if (window.RmeSoapRevision) {
    RmeSoapRevision.voidSoap($(this), 'rawat_inap', url, function() {
      var reloadUrl = baseURL + '/rawat_inap/soap?t=' + mlite.token;
      $.post(reloadUrl, {no_rawat: no_rawat}, function(data) {
        $("#soap").html(data).show();
        if (typeof updateVitalSignsChart === 'function') {
          updateVitalSignsChart();
        }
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
        // console.log(data);
        var url = baseURL + '/rawat_inap/soap?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#soap").html(data).show();
          // Update vital signs chart
          if (typeof updateVitalSignsChart === 'function') {
            updateVitalSignsChart();
          }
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
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
});

// ketika baris data diklik
//$("#display").on("click", ".layanan_obat", function(event){

// tombol batal diklik
$("#form_kontrol").on("click", "#selesai_kontrol", function(event){
  bersih();
  $("#form_berkasdigital").hide();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $("#berkasdigital").hide();
  $("#form_kontrol").hide();
  // $("#kontrol").hide();
  $("#surat_kontrol").hide();
});

// ketika tombol hapus ditekan
$("#surat_kontrol").on("click",".hapus_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_inap/hapuskontrol?t=' + mlite.token;
  var no_reg = $(this).attr("data-no_reg");
  var tanggal_periksa = $(this).attr("data-tanggal_periksa");
  var kd_dokter = $(this).attr("data-kd_dokter");
  var kd_poli = $(this).attr("data-kd_poli");
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_reg: no_reg,
        tanggal_periksa: tanggal_periksa,
        kd_dokter: kd_dokter,
        kd_poli: kd_poli,
        no_rkm_medis: no_rkm_medis
      } ,function(data) {
        // console.log(data);
        var url = baseURL + '/rawat_inap/kontrol?t=' + mlite.token;
        $.post(url, {no_rkm_medis : no_rkm_medis,
        }, function(data) {
          // tampilkan data
          $("#surat_kontrol").html(data).show();
        });
        /*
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
        $('input:text[name=tgl_perawatan]').val("{?=date('Y-m-d')?}");
        $('input:text[name=tgl_registrasi]').val("{?=date('Y-m-d')?}");
        $('input:text[name=jam_rawat]').val("{?=date('H:i:s')?}");
        */
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Surat kontrol telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/rawat_inap/layanan?t=' + mlite.token;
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
  var url    = baseURL + '/rawat_inap/obat?t=' + mlite.token;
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
  $('#rawat_inap_dr').show();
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

  var url = baseURL + '/rawat_inap/savedetail?t=' + mlite.token;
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
    var url = baseURL + '/rawat_inap/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token, {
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
    $('input:text[name=jml_tindakan]').last().val("");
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
  var url = baseURL + '/rawat_inap/hapusdetail?t=' + mlite.token;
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
        var url = baseURL + '/rawat_inap/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian rawat inap telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian gagal dihapus!';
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
  var url = baseURL + '/rawat_inap/hapusresep?t=' + mlite.token;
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
        var url = baseURL + '/rawat_inap/rincian?t=' + mlite.token;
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
  var url = baseURL + '/rawat_inap/hapusresep?t=' + mlite.token;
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
        var url = baseURL + '/rawat_inap/rincian?t=' + mlite.token;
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

// ketika tombol simpan diklik
$("#form_kontrol").on("click", "#simpan_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rkm_medis    = $('input:text[name=no_rkm_medis]').val();
  var no_rawat        = $('input:text[name=no_rawat]').val();
  var tanggal_rujukan = $('input:text[name=tanggal_rujukan]').val();
  var tanggal_datang  = $('input:text[name=tanggal_datang]').val();
  var diagnosa        = $('input:text[name=diagnosa]').val();
  var terapi          = $('input:text[name=terapi]').val();
  var alasan1         = $('textarea[name=alasan1]').val();
  var rtl1            = $('textarea[name=rtl1]').val();
  var poli            = $('select[name=poli]').val();
  var dokter          = $('select[name=dokter]').val();

  var url = baseURL + '/rawat_inap/savekontrol?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  no_rkm_medis   : no_rkm_medis,
  tanggal_rujukan       : tanggal_rujukan,
  tanggal_datang  : tanggal_datang,
  diagnosa : diagnosa,
  terapi  : terapi,
  alasan1      : alasan1,
  rtl1          : rtl1,
  dokter : dokter,
  poli : poli
  }, function(data) {
    // console.log(data);
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_inap/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis : no_rkm_medis,
    }, function(data) {
      // tampilkan data
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=racikan]').val("");
    $('input:text[name=nama_racik]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data surat kontrol telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol simpan diklik
$("#form_kontrol").on("click", "#simpan_kontrol_bpjs", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rkm_medis    = $('input:text[name=no_rkm_medis]').val();
  var no_rawat        = $('input:text[name=no_rawat]').val();
  var tanggal_rujukan = $('input:text[name=tanggal_rujukan]').val();
  var tanggal_datang  = $('input:text[name=tanggal_datang]').val();
  var diagnosa        = $('input:text[name=diagnosa]').val();
  var terapi          = $('input:text[name=terapi]').val();
  var alasan1         = $('textarea[name=alasan1]').val();
  var rtl1            = $('textarea[name=rtl1]').val();
  var poli            = $('select[name=poli]').val();
  var dokter          = $('select[name=dokter]').val();

  var url = baseURL + '/rawat_inap/savekontrolbpjs?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  no_rkm_medis   : no_rkm_medis,
  tanggal_rujukan       : tanggal_rujukan,
  tanggal_datang  : tanggal_datang,
  diagnosa : diagnosa,
  terapi  : terapi,
  alasan1      : alasan1,
  rtl1          : rtl1,
  dokter : dokter,
  poli : poli
  }, function(data) {
    // console.log(data);
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_inap/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis : no_rkm_medis,
    }, function(data) {
      // tampilkan data
      $("#surat_kontrol").html(data).show();
    });
    $('input:text[name=nm_perawatan]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=racikan]').val("");
    $('input:text[name=nama_racik]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data surat kontrol telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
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

$("#form").on("click","#jam_masuk", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_masuk").val(data);
    });
});

$("#form").on("click","#jam_keluar", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_keluar").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

$("#form_berkasdigital").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_berkasdigital #jam_reg").val(data);
    });
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_inap/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#jam_rawat").val(data);
    });
});

// Handler untuk tombol assessment di form SOAP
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
      modalContent.load(baseURL + '/rawat_inap/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_inap/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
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
      modalContent.load(baseURL + '/rawat_inap/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_inap/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Handler untuk tombol buat assessment dari tampil assessment
$(document).on("click", ".buat_assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  
  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessment/' + set_no_rawat + '?t=' + mlite.token);
  }).modal();
  return false;
});

// Handler untuk tombol edit assessment
$(document).on("click", ".edit_assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  
  var modal = $('#assesmentModal');
  var modalContent = $('#assesmentModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessment/' + set_no_rawat + '?t=' + mlite.token);
  }).modal();
  return false;
});

// Handler untuk tombol hapus assessment
$(document).on("click", ".hapus_assesment", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  
  bootbox.confirm("Apakah Anda yakin ingin menghapus data assessment ini?", function(result){
    if (result){
      $.post(baseURL + '/rawat_inap/assessmentdelete?t=' + mlite.token, {
        no_rawat: no_rawat
      }, function(data) {
        if(data.status == 'success') {
          // Reload tampilan assessment
          var set_no_rawat = no_rawat.replace(/\//g, '');
          $('.tampildata_assessment').load(baseURL + '/rawat_inap/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
        } else {
          alert('Error: ' + data.msg);
        }
      }, 'json');
    }
  });
});

// Handler untuk copy data SOAP sebagai fallback assessment
$(document).on("click", ".copy_soap", function(event){
  event.preventDefault();
  
  // Ambil data dari tombol
  var suhu_tubuh = $(this).data('suhu_tubuh');
  var tensi = $(this).data('tensi');
  var nadi = $(this).data('nadi');
  var respirasi = $(this).data('respirasi');
  var tinggi = $(this).data('tinggi');
  var berat = $(this).data('berat');
  var gcs = $(this).data('gcs');
  var kesadaran = $(this).data('kesadaran');
  var alergi = $(this).data('alergi');
  var keluhan = $(this).data('keluhan');
  var pemeriksaan = $(this).data('pemeriksaan');
  var penilaian = $(this).data('penilaian');
  var rtl = $(this).data('rtl');
  var spo2 = $(this).data('spo2');
  
  // Isi form assessment dengan data SOAP
  if($('#assesmentModal').hasClass('in')) {
    $('input[name="pemeriksaan_suhu"]').val(suhu_tubuh);
    $('input[name="pemeriksaan_td"]').val(tensi);
    $('input[name="pemeriksaan_nadi"]').val(nadi);
    $('input[name="pemeriksaan_rr"]').val(respirasi);
    $('input[name="pemeriksaan_tb"]').val(tinggi);
    $('input[name="pemeriksaan_bb"]').val(berat);
    $('input[name="pemeriksaan_gcs"]').val(gcs);
    $('input[name="riwayat_alergi"]').val(alergi);
    $('textarea[name="rps"]').val(keluhan);
    $('textarea[name="rencana"]').val(rtl);
    $('input[name="pemeriksaan_spo2"]').val(spo2);
    
    // Trigger BMI calculation jika ada
    if(typeof calculateBMI === 'function') {
      calculateBMI();
    }
  }
});

// Handler untuk tombol Assessment Nyeri di form SOAP
$("#form_soap").on("click",".assessment_nyeri", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();

  if (!no_rawat) {
    alert('Pilih pasien terlebih dahulu!');
    return false;
  }

  var modal = $('#assessmentNyeriModal');
  var modalContent = $('#assessmentNyeriModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment nyeri dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessmentnyeri/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment nyeri yang sudah ada
        $('.tampildata').load(baseURL + '/rawat_inap/assessmentnyeritampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Handler untuk Assessment Nyeri di display juga
$("#display").on("click",".assessment_nyeri", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");

  var modal = $('#assessmentNyeriModal');
  var modalContent = $('#assessmentNyeriModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      // Load form assessment nyeri dengan data pasien
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessmentnyeri/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment nyeri yang sudah ada
        $('.tampildata').load(baseURL + '/rawat_inap/assessmentnyeritampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Handler untuk tombol buat assessment nyeri dari tampil assessment nyeri
$(document).on("click", ".buat_assessment_nyeri", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  
  var modal = $('#assessmentNyeriModal');
  var modalContent = $('#assessmentNyeriModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessmentnyeri/' + set_no_rawat + '?t=' + mlite.token);
  }).modal();
  return false;
});

// Handler untuk tombol edit assessment nyeri
$(document).on("click", ".edit_assessment_nyeri", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  
  var modal = $('#assessmentNyeriModal');
  var modalContent = $('#assessmentNyeriModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      var set_no_rawat = no_rawat.replace(/\//g, '');
      modalContent.load(baseURL + '/rawat_inap/assessmentnyeri/' + set_no_rawat + '?t=' + mlite.token);
  }).modal();
  return false;
});

// Handler untuk tombol hapus assessment nyeri
$(document).on("click", ".hapus_assessment_nyeri", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).data('no_rawat');
  var tanggal = $(this).data('tanggal');
  
  bootbox.confirm("Apakah Anda yakin ingin menghapus data assessment nyeri ini?", function(result){
    if (result){
      $.post(baseURL + '/rawat_inap/hapusassessmentnyeri?t=' + mlite.token, {
        no_rawat: no_rawat,
        tanggal: tanggal
      }, function(data) {
        try {
          var response = typeof data === 'string' ? JSON.parse(data) : data;
          if(response.status === 'success') {
            alert(response.message);
            // Reload tampilan assessment nyeri
            var set_no_rawat = no_rawat.replace(/\//g, '');
            $('.tampildata').load(baseURL + '/rawat_inap/assessmentnyeritampil/' + set_no_rawat + '?t=' + mlite.token);
          } else {
            alert('Error: ' + response.message);
          }
        } catch(e) {
          // Fallback for non-JSON response
          alert('Data assessment nyeri berhasil dihapus!');
          var set_no_rawat = no_rawat.replace(/\//g, '');
          $('.tampildata').load(baseURL + '/rawat_inap/assessmentnyeritampil/' + set_no_rawat + '?t=' + mlite.token);
        }
      }).fail(function(xhr, status, error) {
        alert('Terjadi kesalahan saat menghapus data: ' + error);
      });
    }
  });
});

// Load Vital Signs Chart
function loadVitalSignsChart() {
  console.log('loadVitalSignsChart() called');
  
  var no_rawat = $('input[name="no_rawat"]').val();
  console.log('no_rawat:', no_rawat);
  
  if (!no_rawat) {
    console.log('No rawat not found, showing no-data message');
    $('#chart-no-data').show();
    $('#chart-loading').hide();
    return;
  }
  
  // Check if Chart.js is loaded
  if (typeof Chart === 'undefined') {
    console.error('Chart.js is not loaded!');
    $('#chart-no-data').show();
    $('#chart-loading').hide();
    return;
  }
  
  $('#chart-loading').show();
  $('#chart-no-data').hide();
  
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/rawat_inap/vitalsignschart?t=' + mlite.token;
  
  $.post(url, {no_rawat: no_rawat}, function(data) {
    console.log('Raw data:', data);
    $('#chart-loading').hide();
    
    if (data.labels && data.labels.length > 0) {
      createVitalSignsChart(data);
    } else {
      $('#chart-no-data').show();
    }
  }, 'json').fail(function() {
    $('#chart-loading').hide();
    $('#chart-no-data').show();
  });
}

// Create Vital Signs Chart
function createVitalSignsChart(chartData) {
  console.log('createVitalSignsChart() called with data:', chartData);
  
  // Check if Chart.js is loaded
  if (typeof Chart === 'undefined') {
    console.error('Chart.js is not loaded in createVitalSignsChart!');
    return;
  }
  
  var ctx = document.getElementById('vitalSignsChart');
  
  // Check if canvas element exists
  if (!ctx) {
    console.error('Canvas element vitalSignsChart not found');
    return;
  }
  
  console.log('Canvas element found, getting 2D context');
  ctx = ctx.getContext('2d');
  
  // Destroy existing chart if exists
  if (vitalSignsChart && typeof vitalSignsChart.destroy === 'function') {
    vitalSignsChart.destroy();
  }

  // Filter out Height and Weight datasets (which use yAxisID: 'y1')
  if (chartData.datasets) {
    chartData.datasets = chartData.datasets.filter(function(dataset) {
      return dataset.yAxisID !== 'y1';
    });
  }
  
  vitalSignsChart = new Chart(ctx, {
    type: 'line',
    data: chartData,
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: {
        mode: 'index',
        intersect: false,
      },
      plugins: {
        title: {
          display: true,
          text: 'Grafik Tren Tanda Vital Pasien'
        },
        legend: {
          display: true,
          position: 'top'
        },
        tooltip: {
          callbacks: {
            label: function(context) {
              var label = context.dataset.label || '';
              if (label) {
                label += ': ';
              }
              if (context.parsed.y !== null) {
                label += context.parsed.y;
              }
              return label;
            }
          }
        }
      },
      scales: {
        x: {
          display: true,
          title: {
            display: true,
            text: 'Waktu Pemeriksaan'
          }
        },
        y: {
          type: 'linear',
          display: true,
          position: 'left',
          title: {
            display: true,
            text: 'Nilai Tanda Vital'
          },
          beginAtZero: false
        }
      }
    }
  });
}

// Update chart after saving SOAP data
function updateVitalSignsChart() {
  loadVitalSignsChart();
}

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
      var output = JSON.parse(response.data);
      if(output['action'] == 'simpan'){
        if(output['modul'] == 'rawat_inap'){
          $("#rawat_inap #display").show().load(baseURL + '/rawat_inap/display?t=' + mlite.token);
        }
      }
    }catch(e){
      // console.log(e);
    }
  };

  koneksiWebsocket();

{/if}

// Buka data pasien otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'rawat_inap') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  var baseURL = mlite.url + '/' + mlite.admin;

  $.post(baseURL + '/rawat_inap/form?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#form').html(data).show();
    $('#stts_daftar').hide();
    $('#cari_pasien').hide();
    $('#tanggal_keluar').show();
    $('#diagnosa_masuk').hide();
    $('#diagnosa_keluar').show();
  });
});
{/if}
