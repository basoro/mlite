// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();

// tombol buka form diklik
$("#index").on('click', '#bukaform', function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  $("#form").show().load(baseURL + '/radiologi/form?t=' + mlite.token);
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
  var url = baseURL + '/radiologi/maxid?t=' + mlite.token;
  $.post(url, {
  } ,function(data) {
    $("#no_rawat").val(data);
  });
});

$("#form").on("click","#no_reg", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/radiologi/maxantrian?t=' + mlite.token;
  var kd_poli = $('select[name=kd_poli]').val();

  $.post(url, {
    kd_poli: kd_poli
  } ,function(data) {
    $("#no_reg").val(data);
  });
});

// tombol  diklik
$("#form").on("click", "#simpan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var no_reg = $('input:text[name=no_reg]').val();
  var tgl_registrasi = $('#tgl_registrasi').val();
  var jam_reg = $('#jam_reg').val();
  var no_rkm_medis = $('input:text[name=no_rkm_medis]').val();
  var kd_poli = $('select[name=kd_poli]').val();
  var kd_dokter = $('select[name=kd_dokter]').val();
  var kd_pj = $('select[name=kd_pj]').val();
  var stts_daftar = $('input:hidden[name=stts_daftar]').val();

  var url = baseURL + '/radiologi/save?t=' + mlite.token;

  if(!(stts_daftar == 'Baru' || stts_daftar == 'Lama' || stts_daftar == '-')) {
    bootbox.alert("Isian ada yang kosong. Atau ada tagihan belum diselesaikan. Silahkan hubungi kasir atau admin!");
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
            'modul' : 'radiologi'
        }
        ws.send(JSON.stringify(payload));
      } else {
        $("#display").show().load(baseURL + '/radiologi/display?t=' + mlite.token);
      }
      //bersih();
      $("#status_pendaftaran").hide();
      $.post(baseURL + '/radiologi/cekwaktu?t=' + mlite.token, {
      } ,function(data) {
        $("#form #jam_reg").val(data);
      });
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data pasien telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    });
  }
});

$("#display").on("click",".antrian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $(this).attr("data-no_rawat");
  window.open(baseURL + '/radiologi/antrian?no_rawat=' + no_rawat + '&t=' + mlite.token);
});

$("#rincian").on("click",".cetak_hasil", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var tgl_periksa = $(this).attr("data-tgl_periksa");
  var jam = $(this).attr("data-jam_periksa");
  var status = $('input:text[name=status]').val();
  window.open(baseURL + '/radiologi/cetakhasil?no_rawat=' + no_rawat + '&tgl_periksa=' + tgl_periksa + '&jam=' + jam + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("click",".cetak_permintaan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  window.open(baseURL + '/radiologi/cetakpermintaan?no_rawat=' + no_rawat + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("click",".nota_lab", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  window.open(baseURL + '/radiologi/cetakpermintaan?no_rawat=' + no_rawat + '&status=' + status + '&t=' + mlite.token);
});

$("#rincian").on("keyup", ".parsial_amount_rad", function(event){
  event.preventDefault();
  var v = (this.value || '').replace(/[^0-9]/g, '');
  this.value = v.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
});

$("#rincian").on("click", ".bayar_parsial_rad", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val();
  var status = $('input:text[name=status]').val();
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_periksa = $(this).attr("data-tgl_periksa");
  var jam = $(this).attr("data-jam");
  var metode = $('#parsial_metode_rad').val() || 'Tunai';
  var jumlah_bayar = $(this).closest('.input-group').find('.parsial_amount_rad').val();
  jumlah_bayar = (jumlah_bayar || '0').replace(/[^0-9]/g,'');
  if (Number(jumlah_bayar) <= 0) {
    alert('Jumlah bayar wajib diisi.');
    return;
  }

  bootbox.confirm("Simpan pembayaran parsial untuk tindakan radiologi ini?", function(result){
    if (result) {
      var url = baseURL + '/radiologi/bayarparsial?t=' + mlite.token;
      $.post(url, {
        no_rawat: no_rawat,
        kd_jenis_prw: kd_jenis_prw,
        tgl_periksa: tgl_periksa,
        jam: jam,
        status: status,
        metode: metode,
        jumlah_bayar: jumlah_bayar
      }, function(data) {
        var response = {};
        try { response = (typeof data === 'string') ? JSON.parse(data) : data; } catch(e) { response = data; }
        if (response && (response.status === 'success' || response.status === 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + response.status + '.mp3');
          audio.play();
        }
        if (response && response.status === 'error') {
          alert(response.message || 'Gagal menyimpan pembayaran parsial.');
          return;
        }
        if (response && response.pembayaran_id) {
          window.open(baseURL + '/radiologi/notaparsial?show=kecil&pembayaran_id=' + response.pembayaran_id + '&t=' + mlite.token);
        }
        var refreshUrl = baseURL + '/radiologi/rincian?t=' + mlite.token;
        $.post(refreshUrl, {no_rawat : no_rawat, status: status}, function(html) {
          $("#rincian").html(html).show();
        });
        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
          (response && response.message ? response.message : "Pembayaran parsial berhasil disimpan.")+
          "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
          "</div>").show();
      });
    }
  });
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

// ketika baris data diklik
$("#display").on("click", ".edit", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'radiologi') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/radiologi/form?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  $.post(url, {no_rawat: no_rawat} ,function(data) {
    // tampilkan data
    $("#form").html(data).show();
    var url    				= baseURL + '/radiologi/statusdaftar?t=' + mlite.token;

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
  var url = baseURL + '/radiologi/hapus?t=' + mlite.token;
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
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'radiologi'
          }
          ws.send(JSON.stringify(payload));
        } else {
          // sembunyikan form, tampilkan data yang sudah di perbaharui, tampilkan notif
          $("#display").load(baseURL + '/radiologi/display?t=' + mlite.token);
        }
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
  var url    = baseURL + '/radiologi/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status: status} ,function(data) {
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
  var url    = baseURL + '/radiologi/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'belum';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status} ,function(data) {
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
  var url    = baseURL + '/radiologi/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'selesai';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status} ,function(data) {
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
  var url    = baseURL + '/radiologi/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'lunas';
  var status  = $('input:hidden[name=status]').val();

  if(periode_rawat_jalan == '') {
    alert('Tanggal awal masih kosong!')
  }
  if(periode_rawat_jalan_akhir == '') {
    alert('Tanggal akhir masih kosong!')
  }

  $.post(url, {periode_rawat_jalan: periode_rawat_jalan, periode_rawat_jalan_akhir: periode_rawat_jalan_akhir, status_periksa: status_periksa, status: status} ,function(data) {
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

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  bersih();
  $.post(baseURL + '/radiologi/cekwaktu?t=' + mlite.token, {
  } ,function(data) {
    $("#form_rincian #jam_reg").val(data);
  });
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
});

// ketika baris data diklik
//$("#display").on("click", ".layanan_obat", function(event){

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/radiologi/layananradiologi?t=' + mlite.token;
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
});

// ketika tombol simpan diklik
$("#form_rincian").on("click", "#simpan_rincian", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat        = $('input:text[name=no_rawat]').val();
  var kd_jenis_prw 	  = $('input:hidden[name=kd_jenis_prw]').val();
  var provider        = $('select[name=provider]').val();
  var kode_provider   = $('input:text[name=kode_provider]').val();
  var tgl_perawatan   = $('input:text[name=tgl_perawatan]').val();
  var jam_rawat       = $('input:text[name=jam_reg]').val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var status          = $('input:text[name=status]').val();

  var url = baseURL + '/radiologi/savedetail?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  kd_jenis_prw   : kd_jenis_prw,
  provider       : provider,
  kode_provider  : kode_provider,
  tgl_perawatan  : tgl_perawatan,
  jam_rawat      : jam_rawat,
  biaya          : biaya,
  aturan_pakai   : aturan_pakai,
  kat            : kat,
  jml            : jml,
  status         : status
  }, function(data) {
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat, status : status
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
      //bersih();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=kode_provider]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

$("#rincian").on("click",".hasil_radiologi", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/radiologi/savehasil?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_periksa = $(this).attr("data-tgl_periksa");
  var jam_periksa = $(this).attr("data-jam_periksa");
  var status = $(this).attr("data-status");

  var set_stok = ''
      + '<div class="form-group">'
      + '<div class="form-group">'
      + '<label>Hasil</label>'
      + '<textarea name="hasil" id="hasil" rows="4" class="form-control""></textarea>'
      + '</div>'
      + '<div class="form-group">'
      + '<label>Upload</label>'
      + '<form method="post" action="" enctype="multipart/form-data">'
      + '  Select file : <input type="file" name="file" id="file" class="form-control"><br>'
      + '  <input type="button" class="btn btn-info" value="Upload" id="btn_upload">'
      + '  <input type="button" class="btn btn-success" value="Upload Mini PACS (CR)" id="btn_upload_pacs" style="margin-left: 5px;">'
      + '</form>'
      + '<div id="preview"></div>'
      + '</div>'
      + '<div id="preview_hasil"></div>'
      + '</div>'
      + '';

  // tampilkan dialog konfirmasi
  var box = bootbox.dialog({
    message: set_stok,
    size: 'large',
    title: 'Input Hasil Radiologi',
    buttons: {
      main: {
        label: 'Simpan',
        className: 'btn-primary',
        callback() {
          var hasil = $('#hasil').val();
          //console.log(tgl_keluar);
          $.post(url, {
            no_rawat: no_rawat,
            tgl_periksa: tgl_periksa,
            jam_periksa: jam_periksa,
            hasil: hasil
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
                  'modul' : 'radiologi'
              }
              ws.send(JSON.stringify(payload));
            }
            // sembunyikan form, tampilkan data yang sudah di perbaharui, tampilkan notif
            //$("#display").load(baseURL + '/rawat_inap/display?t=' + mlite.token);
            var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
            $.post(url, {no_rawat : no_rawat, status : status
            }, function(data) {
              // tampilkan data
              $("#rincian").html(data).show();
            });
            $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
            "Hasil radiologi telah disimpan!"+
            "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
            "</div>").show();
          });
        }
      },
      cancel: {
        label: "Cancel",
        className: "btn-default"
      }
    }
  });
  box.on("shown.bs.modal", function() {
    $('#btn_upload').click(function(){

      var baseURL = mlite.url + '/' + mlite.admin;
      var url= baseURL + '/radiologi/uploadhasil?t=' + mlite.token;

      var fd = new FormData();
      var files = $('#file')[0].files[0];
      fd.append('file',files);
      fd.append('no_rawat',no_rawat);
      fd.append('tgl_periksa',tgl_periksa);
      fd.append('jam_periksa',jam_periksa);
      // AJAX request
      $.ajax({
        url: url,
        type: 'post',
        data: fd,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function(data)
        {
            if(data.status == 'success')
            {
                $('#preview').append("<img src='"+data.result+"' width='100' height='100' style='display: inline-block;'>");
            }
            else if(data.status == 'failure')
            {
                bootbox.alert(data.result);
            }
        }
      });
    });

    $('#btn_upload_pacs').click(function(){
      var baseURL = mlite.url + '/' + mlite.admin;
      var url= baseURL + '/mini_pacs/apiupload?t=' + mlite.token;

      var fd = new FormData();
      var files = $('#file')[0].files[0];
      if(!files) {
        bootbox.alert("Silakan pilih file gambar (JPEG/PNG) terlebih dahulu.");
        return;
      }
      fd.append('file_image',files);
      fd.append('no_rawat',no_rawat);
      fd.append('modality','CR');

      var btn = $(this);
      var oldVal = btn.val();
      btn.prop('disabled', true).val('Uploading...');

      $.ajax({
        url: url,
        type: 'post',
        data: fd,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function(data)
        {
            btn.prop('disabled', false).val(oldVal);
            if(data.status == 'success')
            {
                bootbox.alert("Berhasil mengunggah dan mengkonversi ke Mini PACS!");
                if(data.result) {
                    $('#preview').append("<img src='"+data.result+"' width='100' height='100' style='display: inline-block; margin: 5px; border: 2px solid #555;'>");
                }
            }
            else
            {
                bootbox.alert(data.message || 'Gagal mengunggah');
            }
        },
        error: function() {
            btn.prop('disabled', false).val(oldVal);
            bootbox.alert("Terjadi kesalahan jaringan.");
        }
      });
    });
  });

  box.modal('show');
  //$('select').selectator();
  event.stopPropagation();
  return false;
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".validasi_permintaan_radiologi", function(event){
  event.preventDefault();
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/radiologi/validasipermintaanradiologi?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_permintaan = $(this).attr("data-tgl_permintaan");
  var jam_permintaan = $(this).attr("data-jam_permintaan");
  var noorder = $(this).attr("data-noorder");
  var status  = $('input:text[name=status]').val();

  //console.log(no_rawat + ' - ' + noorder + ' - ' + tgl_permintaan + ' - ' + jam_permintaan);
  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menvalidasi data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_permintaan: tgl_permintaan,
        jam_permintaan: jam_permintaan,
        noorder: noorder,
        status: status
      } ,function(data) {
        // console.log(data);
        var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat, status: status
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Validasi permintaan laboratorium telah selesai!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});
$("#rincian").on("click",".validasi_hasil_radiologi", function(event){
  event.preventDefault();
  var baseURL = mlite.url + '/' + mlite.admin;
  var url = baseURL + '/radiologi/validasihasilradiologi?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_permintaan = $(this).attr("data-tgl_permintaan");
  var jam_permintaan = $(this).attr("data-jam_permintaan");
  var noorder = $(this).attr("data-noorder");
  var status  = $('input:text[name=status]').val();

  //console.log(no_rawat + ' - ' + noorder + ' - ' + tgl_permintaan + ' - ' + jam_permintaan);
  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menvalidasi data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_permintaan: tgl_permintaan,
        jam_permintaan: jam_permintaan,
        noorder: noorder,
        status: status
      } ,function(data) {
        // console.log(data);
        var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat, status: status
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Validasi permintaan laboratorium telah selesai!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});
$(".alert-dismissible").fadeTo(3000, 500).slideUp(500);

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_radiologi", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/radiologi/hapusradiologi?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var kd_jenis_prw = $(this).attr("data-kd_jenis_prw");
  var tgl_perawatan = $(this).attr("data-tgl_periksa");
  var jam_rawat = $(this).attr("data-jam_periksa");
  var provider = $(this).attr("data-provider");
  var status          = $('input:text[name=status]').val();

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
        var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat, status : status
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian radiologi telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian radiologi gagal dihapus!';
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
$("#rincian").on("click",".hapus_hasil_radiologi", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/radiologi/hapushasilradiologi?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_periksa");
  var jam_rawat = $(this).attr("data-jam_periksa");
  var status          = $('input:text[name=status]').val();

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
        var url = baseURL + '/radiologi/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat, status : status
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian hasil radiologi telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Data rincian hasil radiologi gagal dihapus!';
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
    var url = baseURL + '/radiologi/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form #jam_reg").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/radiologi/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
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
        if(output['modul'] == 'rawat_jalan' || output['modul'] == 'igd'){
          $("#radiologi #display").show().load(baseURL + '/radiologi/display?t=' + mlite.token);
        }
      }
      if(output['action'] == 'permintaan_radiologi'){
        if(output['modul'] == 'dokter_ralan' || output['modul'] == 'dokter_ranap'){
          var audio = new Audio('{?=url()?}/assets/sound/alarm.mp3');
          audio.play();    
        }
      }
    }catch(e){
      // console.log(e);
    }
  }
  
  
  koneksiWebsocket();

{/if}

// Buka data pasien otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'radiologi') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  var baseURL = mlite.url + '/' + mlite.admin;

  $.post(baseURL + '/radiologi/form?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#form').html(data).show();
    $.post(baseURL + '/radiologi/statusdaftar?t=' + mlite.token, {no_rawat: noRawat}, function (status) {
      $('#stts_daftar').html(status).show();
    });
  });
});
{/if}
