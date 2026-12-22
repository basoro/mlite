// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#form_berkasdigital").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$("#form_kontrol").hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/rawat_jalan/form?t=' + mlite.token);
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
  var url = baseURL + '/rawat_jalan/maxid?t=' + mlite.token;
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
  var url = baseURL + '/rawat_jalan/maxantrian?t=' + mlite.token;
  var tgl_registrasi = $('#tgl_registrasi').val();
  var kd_poli = $('select[name=kd_poli]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();

  $.post(url, {
    kd_poli: kd_poli,
    kd_dokter: kd_dokter,
    tgl_registrasi: tgl_registrasi
  } ,function(data) {
    if(data == '888888') {
      alert('Kuota pendaftaran sudah terpenuhi.\nSilahkan pilih tanggal lain atau pilih dokter lain.');
      $("#no_reg").val();
      $('input:text[name=no_reg]').attr("disabled", true);
    } else if(data == '999999') {
      alert('Kuota pendaftaran sudah terpenuhi.\nSilahkan pilih tanggal lain.');
      $("#no_reg").val();
      $('input:text[name=no_reg]').attr("disabled", true);
    } else {
      $("#no_reg").val(data);
    }
  });
});

$("#form").on("click", "#simpan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  var no_rawat = $('input:text[name=no_rawat]').val();
  var no_reg = $('input:text[name=no_reg]').val();
  var tgl_registrasi = $('#tgl_registrasi').val();
  var jam_reg = $('#jam_reg').val();
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  var kd_poli = $('select[name=kd_poli]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();
  var kd_pj = $('select[name=kd_pj]').val();
  var stts_daftar = $('input:hidden[name=stts_daftar]').val();

  var url = baseURL + '/rawat_jalan/save?t=' + mlite.token;

  if(no_rawat == '') {
    alert('Nomor rawat masih kosong!')
  }
  else if(no_reg == '') {
    alert('Nomor antrian masih kosong!')
  }
  else if(no_rkm_medis == '') {
    alert('Data pasien rawat masih kosong! Silahkan pilih pasien.')
  }
  else if(!(stts_daftar == 'Baru' || stts_daftar == 'Lama')) {
    bootbox.alert("Ada tagihan belum diselesaikan. Silahkan hubungi kasir atau admin!");
  } else {
    $.post(url,{
      no_rawat: no_rawat,
      no_reg: no_reg,
      tgl_registrasi: tgl_registrasi,
      jam_reg: jam_reg,
      no_rkm_medis: no_rkm_medis,
      kd_poli: kd_poli,
      kd_dokter: kd_dokter,
      kd_pj: kd_pj,
      stts_daftar: stts_daftar
    },function(data) {
      console.log(data);
      if (typeof data === 'string') data = JSON.parse(data);
      var audio = new Audio('{?=url()?}/assets/sound/' + data.status + '.mp3');
      audio.play();
      if(data.status == 'success') {
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'rawat_jalan'
          }
          ws.send(JSON.stringify(payload));
          console.log(payload);
        } else {
          $("#display").show().load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
        }
        bersih();
        $("#status_pendaftaran").hide();
        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data pendaftaran rawat jalan telah disimpan!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }
      if(data.status == 'error') {
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Gagal menyimpan data pendaftaran rawat jalan!<br>"+
        data.msg+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }
    });
  }
  event.preventDefault();
});



$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/rawat_jalan/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'rawat_jalan') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/rawat_jalan/statusdaftar?t=' + mlite.token;

    $.post(url, {no_rawat: no_rawat} ,function(data) {
      $("#stts_daftar").html(data).show();
      var get_stts_daftar = $('input:text[name=get_stts_daftar]').val();
      $('input:hidden[name=stts_daftar]').val(get_stts_daftar);
    });
  });
  {/if}
});

// ketika tombol hapus ditekan
$("#form").on("click","#hapus", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapus?t=' + mlite.token;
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
        $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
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

  var d = new Date();
  var curr_date = d.getFullYear() + "-" + (d.getMonth()+1) + "-" + d.getDate();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");
  var no_peserta = $(this).attr("data-no_peserta");

  var url = baseURL + '/vclaim/bynokartu/' + no_peserta + '/' + curr_date + '?t=' + mlite.token;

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
  $("#form_kontrol").hide();
  $("#form_sep").show();
  $("#bukaform").hide();
});


$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/rawat_jalan/display?t=' + mlite.token;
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
    $("#form_kontrol").hide();
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

  event.stopPropagation();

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
    var alergi          = $('input:text[name=alergi]').val();
    var lingkar_perut   = $('input:text[name=lingkar_perut]').val();
    var keluhan         = $('textarea[name=keluhan]').val();
    var pemeriksaan     = $('textarea[name=pemeriksaan]').val();
    var penilaian       = $('textarea[name=penilaian]').val();
    var rtl             = $('textarea[name=rtl]').val();
    var instruksi       = $('textarea[name=instruksi]').val();
    var evaluasi        = $('textarea[name=evaluasi]').val();
    var spo2            = $('input:text[name=spo2]').val();
    var stts_daftar     = $('input[name=stts_daftar]:checked').val() || '';
    var kasus_poli      = $('input[name=kasus_poli]:checked').val() || $('input[name=status_poli]:checked').val() || '';

    var url = baseURL + '/rawat_jalan/savesoap?t=' + mlite.token;
    var payload = {no_rawat : no_rawat,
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
    spo2 : spo2,
    stts_daftar : stts_daftar,
    kasus_poli : kasus_poli
    };

    var afterSave = function(data) {
      // tampilkan data
      $("#display").hide();
      var url = baseURL + '/rawat_jalan/soap?t=' + mlite.token;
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
      RmeSoapRevision.saveSoap('rawat_jalan', url, payload, afterSave);
    } else {
      $.post(url, payload, afterSave);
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

  // Tandai mode koreksi (kunci tanggal/jam & tampilkan alasan bila perlu).
  if (window.RmeSoapRevision) {
    RmeSoapRevision.enterEdit($(this), 'rawat_jalan');
  }

});

// ketika tombol hapus ditekan
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapussoap?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");

  // Batalkan sebagai VOID berjejak audit, bukan DELETE permanen.
  if (window.RmeSoapRevision) {
    var $voidBtn = $(this);
    RmeSoapRevision.voidSoap($voidBtn, 'rawat_jalan', url, function() {
      $.post(baseURL + '/rawat_jalan/soap?t=' + mlite.token, {no_rawat : no_rawat}, function(data) {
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
        var url = baseURL + '/rawat_jalan/soap?t=' + mlite.token;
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
  $("#form_kontrol").hide();
  $("#surat_kontrol").hide();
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
  $("#form_kontrol").hide();
  $("#surat_kontrol").hide();
});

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
  $("#surat_kontrol").hide();
});

// ketika tombol hapus ditekan
$("#surat_kontrol").on("click",".hapus_kontrol", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapuskontrol?t=' + mlite.token;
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
        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        //console.log(data);
        var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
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
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Surat kontrol gagal dihapus!';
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

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/rawat_jalan/layanan?t=' + mlite.token;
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
  $("#form_kontrol").hide();
});

// ketika tombol panggil ditekan
$("#display").on("click",".panggil", function(event){
  event.preventDefault();

  var nm_pasien 	= $(this).attr("data-nm_pasien");
  var nm_poli = $(this).attr("data-nm_poli");
  var no_reg = $(this).attr("data-no_reg");
  function play (){
    responsiveVoice.speak(
      nm_pasien + ", nomor antrian " + no_reg + ", ke " + nm_poli ,"Indonesian Male", {pitch: 1,rate: 0.8,volume: 2}
    );
  }
  play();

});
// akhir kode panggil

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

  var url = baseURL + '/rawat_jalan/savedetail?t=' + mlite.token;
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

    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token, {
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
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_detail", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/rawat_jalan/hapusdetail?t=' + mlite.token;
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
        var url = baseURL + '/rawat_jalan/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian rawat jalan telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian rawat jalan gagal dihapus!';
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

  var url = baseURL + '/rawat_jalan/savekontrol?t=' + mlite.token;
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
    //console.log(data);
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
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
$("#form_kontrol").on("click", "#add_antrian_bpjs", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
    event.preventDefault();
    var no_rkm_medis    = $('input:text[name=no_rkm_medis]').val();
    var no_rujukan      = $('input:text[name=sep_nomor_rujukan]').val();
    var no_skpd         = $('input:text[name=sep_nomor_skdp]').val();
    var no_rawat_        = $('input:text[name=no_rawat]').val();
    var set_no_rawat = no_rawat_.replace(/\//g, '');
    var tanggal_datang  = $('input:text[name=tanggal_datang]').val();
    var no_rawat        = "booking_registrasix"+tanggal_datang;
    var jenis_kunjungan = 2;
    var nomor_rujukan   = 'BKG'+set_no_rawat;

    var loadURL =  baseURL + '/vclaim/addantrian/' + no_rkm_medis + '/' + no_rawat + '/' + nomor_rujukan + '/' + jenis_kunjungan + '?t=' + mlite.token;
    var modal = $('#add_antrianModal');
    var modalContent = $('#add_antrianModal .modal-content');

    modal.off('show.bs.modal');
    modal.on('show.bs.modal', function () {
        modalContent.load(loadURL);
    }).modal();
    return false;
});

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

  var url = baseURL + '/rawat_jalan/savekontrolbpjs?t=' + mlite.token;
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
    //console.log(data);
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/rawat_jalan/kontrol?t=' + mlite.token;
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

$("#form").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

$("#form_berkasdigital").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_berkasdigital #jam_reg").val(data);
    });
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/rawat_jalan/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#jam_rawat").val(data);
    });
});

$("#form_soap").on("click","#odontogram", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var id_pasien = $('input:text[name=no_rkm_medis]').val();
  var loadURL =  baseURL + '/rawat_jalan/odontogram/' + id_pasien + '?t=' + mlite.token;

  var modal = $('#odontogramModal');
  var modalContent = $('#odontogramModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      modalContent.load(loadURL);
  }).modal();
  return false;
});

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
      modalContent.load(baseURL + '/rawat_jalan/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_jalan/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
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
      modalContent.load(baseURL + '/rawat_jalan/assessment/' + set_no_rawat + '?t=' + mlite.token, function() {
        // Load data assessment yang sudah ada
        $('.tampildata_assessment').load(baseURL + '/rawat_jalan/assessmenttampil/' + set_no_rawat + '?t=' + mlite.token);
      });
  }).modal();
  return false;
});

// Event delegation untuk rujuk internal - bekerja untuk elemen dinamis
$(document).on('click', 'a[href="#rujuk_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var url = baseURL + '/rawat_jalan/rujukaninternal?t=' + mlite.token;
  var url_get = baseURL + '/rawat_jalan/getrujukaninternal?t=' + mlite.token;

  $.post(url_get, {no_rawat: no_rawat}, function(data) {
    var rujukan = JSON.parse(data);
    var kd_poli_val = '';
    var kd_dokter_val = '';
    var isi_rujukan_val = '';
    var jawab_rujukan_val = '';
    var disabled_attr = '';

    if(rujukan) {
        kd_poli_val = rujukan.kd_poli;
        kd_dokter_val = rujukan.kd_dokter;
        isi_rujukan_val = rujukan.isi_rujukan;
        jawab_rujukan_val = rujukan.jawab_rujukan;
        disabled_attr = ' disabled';
    }

    var rujuk_internal = ''
        + '<div class="form-group">'
        + '<label for="status_keluar">Pilih Poli</label>'
        + '<select name="kd_poli" id="kd_poli" class="form-control" data-use-dimmer="false">'
        + '{loop: $mlite.poliklinik}'
        + '<option value="{$value.kd_poli}">{$value.nm_poli}</option>'
        + '{/loop}'
        + '</select>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Pilih Dokter</label>'
        + '<select name="kd_dokter" id="kd_dokter" class="form-control" data-use-dimmer="false">'
        + '{loop: $mlite.dokter}'
        + '<option value="{$value.kd_dokter}">{$value.nm_dokter}</option>'
        + '{/loop}'
        + '</select>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Isi Rujukan</label>'
        + '<textarea name="isi_rujukan" id="isi_rujukan" class="form-control" rows="6">' + isi_rujukan_val + '</textarea>'
        + '</div>'
        + '<div class="form-group">'
        + '<label for="status_keluar">Jawab Rujukan</label>'
        + '<textarea name="jawab_rujukan" id="jawab_rujukan" class="form-control" rows="6" ' + disabled_attr + '>' + jawab_rujukan_val + '</textarea>'
        + '</div>'
        + '';

    // tampilkan dialog konfirmasi
    bootbox.dialog({
      message: rujuk_internal,
      title: 'Rujuk Internal',
      buttons: {
        main: {
          label: 'Simpan',
          className: 'btn-primary',
          callback() {
            var kd_poli = $('#kd_poli').val();
            var kd_dokter = $('#kd_dokter').val();
            var isi_rujukan = $('#isi_rujukan').val();
            var jawab_rujukan = $('#jawab_rujukan').val();  
            $.post(url, {
              no_rawat: no_rawat,
              kd_poli: kd_poli,
              kd_dokter: kd_dokter,
              isi_rujukan: isi_rujukan,
              jawab_rujukan: jawab_rujukan,
            } ,function(data) {
              var data = JSON.parse(data);
              alert(data.message);
              // Reload display setelah simpan
              $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
            });
          }
        }
      }
    });

    // Set values for selects if they exist
    if(kd_poli_val) {
        $('#kd_poli').val(kd_poli_val);
    }
    if(kd_dokter_val) {
        $('#kd_dokter').val(kd_dokter_val);
    }

    $('select').not(':disabled').selectator();
  });

  event.stopPropagation();
  return false;
});

// Event delegation untuk edit rujukan internal
$(document).on('click', 'a[href="#jawab_rujukan_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var dokter_tujuan = $(this).attr("data-dokter_tujuan");
  var poli_tujuan = $(this).attr("data-poli_tujuan");
  var keterangan = $(this).attr("data-keterangan");
  var keterangan_jawab = $(this).attr("data-keterangan_jawab");
  var url = baseURL + '/rawat_jalan/editrujukaninternal?t=' + mlite.token;
  var edit_rujukan_internal = ''
      + '<div class="form-group">'
      + '<label for="status_keluar">Poli Tujuan</label>'
      + '<input type="text" value="' + poli_tujuan + '" class="form-control" readonly>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Dokter Tujuan</label>'
      + '<input type="text" value="' + dokter_tujuan + '" class="form-control" readonly>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Isi Rujukan</label>'
      + '<textarea name="isi_rujukan" id="isi_rujukan" class="form-control" rows="6" readonly> ' + keterangan + ' </textarea>'
      + '</div>'
      + '<div class="form-group">'
      + '<label for="status_keluar">Jawab Rujukan</label>'
      + '<textarea name="jawab_rujukan" id="jawab_rujukan" class="form-control" rows="6" required> ' + keterangan_jawab + ' </textarea>'
      + '</div>'
      + '';

  // tampilkan dialog konfirmasi
  bootbox.dialog({
    message: edit_rujukan_internal,
    title: 'Jawab Rujukan Internal',
    buttons: {
      main: {
        label: 'Update',
        className: 'btn-primary',
        callback() {
          var jawab_rujukan = $('#jawab_rujukan').val();
          $.post(url, {
            no_rawat: no_rawat,
            jawab_rujukan: jawab_rujukan,
          } ,function(data) {
            var data = JSON.parse(data);
            alert(data.message);
            // Reload display setelah update
            $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
          });
        }
      }
    }
  });
  $('select').selectator();
  event.stopPropagation();
  return false;
});

// Event delegation untuk hapus rujukan internal
$(document).on('click', 'a[href="#hapus_rujukan_internal"]', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  var url = baseURL + '/rawat_jalan/hapusrujukaninternal?t=' + mlite.token;

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus rujukan internal ini?", function(result){
    if (result){
      $.post(url, {
        no_rawat: no_rawat
      } ,function(data) {
        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          var $err = $('<div>').html(data);
          var judul = $err.find('h4').text().trim();
          var isi = $err.find('p').text().trim();
          alert(judul || isi || 'Terjadi kesalahan pada server');
          return;
        }
        // console.log(data);
        var data = JSON.parse(data);
        alert(data.message);
        // Reload display setelah hapus
        $("#display").load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Rujukan internal gagal dihapus!';
        try {
          var res = JSON.parse(xhr.responseText);
          if (res && res.message) { pesan = res.message; }
        } catch (e) {}
        alert(pesan);
      });
    }
  });
  event.stopPropagation();
  return false;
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
        if(output['modul'] == 'rawat_jalan'){
          $("#rawat_jalan #display").show().load(baseURL + '/rawat_jalan/display?t=' + mlite.token);
        }
      }
    }catch(e){
      console.log(e);
    }
  }
  
  
  koneksiWebsocket();

{/if}

// Buka data pasien otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'rawat_jalan') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  var baseURL = mlite.url + '/' + mlite.admin;

  $.post(baseURL + '/rawat_jalan/form?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#form').html(data).show();

    $.post(baseURL + '/rawat_jalan/statusdaftar?t=' + mlite.token, {no_rawat: noRawat}, function (stts) {
      $('#stts_daftar').html(stts).show();
      var getSttsDaftar = $('input:text[name=get_stts_daftar]').val();
      $('input:hidden[name=stts_daftar]').val(getSttsDaftar);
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
