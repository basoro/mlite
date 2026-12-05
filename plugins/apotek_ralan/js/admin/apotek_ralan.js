// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$('#daftar_racikan').hide();

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
  var periode_rawat_jalan  = $('input:text[name=periode_rawat_jalan]').val();
  var periode_rawat_jalan_akhir  = $('input:text[name=periode_rawat_jalan_akhir]').val();
  var status_periksa = 'semua';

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
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$('#manage').on('click', '#selesai_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$('#manage').on('click', '#lunas_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/apotek_ralan/display?t=' + mlite.token;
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
  });

});

$("#display").on("click", ".soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");
  var tgl_registrasi = $(this).attr("data-tgl_registrasi");

  $('input:text[name=no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $('input:text[name=tgl_registrasi]').val(tgl_registrasi);
  $("#display").hide();

  var url = baseURL + '/apotek_ralan/soap?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  }, function(data) {
    // tampilkan data
    $("#form_rincian").hide();
    $("#form").hide();
    $("#notif").hide();
    $("#form_soap").show();
    $("#soap").html(data).show();
  });
});

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
});

// ketika baris data diklik
$("#display").on("click", ".layanan_obat", function(event){
  {if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'apotek_ralan') == true}
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  var nm_pasien = $(this).attr("data-nm_pasien");

  $('input:text[name=no_rawat]').val(no_rawat);
  $('input:text[name=no_rkm_medis]').val(no_rkm_medis);
  $('input:text[name=nm_pasien]').val(nm_pasien);
  $("#display").hide();

  var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  }, function(data) {
    // hapus modal sebelumnya jika ada
    $('#modal_gudangbarang').remove();
    $('.modal-backdrop').remove();
    $('body').removeClass('modal-open');
    
    // tampilkan data
    $("#form_rincian").show();
    $("#form").hide();
    $("#notif").hide();
    $("#rincian").html(data).show();
  });
  {/if}
});

// ketika inputbox pencarian diisi
$('input:text[name=obat]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/apotek_ralan/obat?t=' + mlite.token;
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
$("#obat").on("click", ".pilih_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kode_brng = $(this).attr("data-kode_brng");
  var nama_brng = $(this).attr("data-nama_brng");
  var biaya = $(this).attr("data-dasar");
  var stok = $(this).attr("data-stok");
  var stokminimal = $(this).attr("data-stokminimal");
  var kat = $(this).attr("data-kat");

  if(stok < stokminimal) {
    alert('Stok obat ' + nama_brng + ' tidak mencukupi.');
    $('input:hidden[name=kd_jenis_prw]').val();
    $('input:text[name=nm_perawatan]').val();
    $('input:text[name=biaya]').val();
    $('input:hidden[name=kat]').val();
  } else {
    $('input:hidden[name=kd_jenis_prw]').val(kode_brng);
    $('input:text[name=nm_perawatan]').val(nama_brng);
    $('input:text[name=biaya]').val(biaya);
    $('input:hidden[name=kat]').val(kat);
  }

  $('#obat').hide();
  $('#aturan_pakai').show();
  $('#rawat_jl_dr').show();
});

// ketika inputbox pencarian diisi
$('input:text[name=racikan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/apotek_ralan/racikan?t=' + mlite.token;
  var racikan = $('input:text[name=racikan]').val();

  if(racikan!="") {
      $.post(url, {racikan: racikan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
      console.log(data);
        $("#racikan").html(data).show();
        $("#layanan").hide();
        $("#obat").hide();
        $("#radiologi").hide();
        $("#laboratorium").hide();
      });
  }

});
// end pencarian

// ketika baris data diklik
$("#racikan").on("click", ".pilih_racikan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kd_racik = $(this).attr("data-kd_racik");
  var nm_racik = $(this).attr("data-nm_racik");
  var kat = $(this).attr("data-kat");

  $('input:hidden[name=kd_jenis_prw]').val(kd_racik);
  $('input:text[name=nm_perawatan]').val(nm_racik);
  $('input:text[name=biaya]').val('');
  $('input:hidden[name=kat]').val(kat);

  $('#racikan').hide();
  $('#aturan_pakai').show();
  $('#daftar_racikan').show();

});

$('select').selectator('destroy');
$('.databarang_ajax').selectator({
  labels: {
    search: 'Cari obat...'
  },
  load: function (search, callback) {
    if (search.length < this.minSearchLength) return callback();
    $.ajax({
      url: '{?=url()?}/{?=ADMIN?}/apotek_ralan/ajax?show=databarang&nama_brng=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
      type: 'GET',
      dataType: 'json',
      success: function(data) {
        callback(data.slice(0, 100));
        console.log(data);
      },
      error: function() {
        callback();
      }
    });
  },
  delay: 300,
  minSearchLength: 1,
  valueField: 'kode_brng',
  textField: 'nama_brng'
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
  var jam_rawat       = $('input:text[name=jam_rawat]').val();
  var biaya           = $('input:text[name=biaya]').val();
  var aturan_pakai    = $('input:text[name=aturan_pakai]').val();
  var kat             = $('input:hidden[name=kat]').val();
  var jml             = $('input:text[name=jml]').val();
  var nama_racik      = $('input:text[name=nama_racik]').val();
  var keterangan      = $('textarea[name=keterangan]').val();
  var kode_brng       = JSON.stringify($('select[name=kode_brng]').serializeArray());
  var kandungan       = JSON.stringify($('input:text[name=kandungan]').serializeArray());
  var embalase        = $('input:text[name=embalase]').val();
  var tuslah          = $('input:text[name=tuslah]').val();

  console.log(kode_brng);

  var url = baseURL + '/apotek_ralan/savedetail?t=' + mlite.token;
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
  nama_racik     : nama_racik,
  keterangan     : keterangan,
  kode_brng      : kode_brng,
  kandungan      : kandungan, 
  embalase       : embalase,
  tuslah         : tuslah
  }, function(data) {
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
    "Data pasien telah disimpan!"+
    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
    "</div>").show();
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusresep?t=' + mlite.token;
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
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'apotek_ralan'
          }
          ws.send(JSON.stringify(payload));
        }
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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

// Ambil pesan error dari respons validasi.
// Saat terjadi exception, admin/index.php mengembalikan alert HTML dengan HTTP 200,
// sehingga kegagalan validasi sebelumnya tidak pernah terlihat pengguna.
function mlitePesanErrorValidasi(data) {
  if (typeof data !== 'string' || data.indexOf('alert-danger') === -1) {
    return '';
  }
  var wrapper = document.createElement('div');
  wrapper.innerHTML = data;
  var judul = wrapper.querySelector('h4');
  var isi = wrapper.querySelector('p');
  var teks = judul ? judul.textContent.trim() : '';
  if (isi && isi.textContent.trim()) {
    teks += (teks ? ': ' : '') + isi.textContent.trim();
  }
  return teks || 'terjadi kesalahan pada server';
}

// ketika tombol validasi_resep_obat ditekan
$("#rincian").on("click",".validasi_resep_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/validasiresep?t=' + mlite.token;
  var no_resep = $(this).attr("data-no_resep");
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_peresepan = $(this).attr("data-tgl_peresepan");
  var jam_peresepan = $(this).attr("data-jam_peresepan");
  var jenis_racikan = $(this).attr("data-racikan");
  var penyerahan = $(this).attr("data-penyerahan");

  var $tbody = $(this).closest('tbody.resep-group');
  var $rows = $tbody.find('tr.item-row');
  var valid = true;
  var msg = "";
  var embalaseData = {};
  var tuslahData = {};
  var jumlahData = {};
  var kandunganData = {};
  var aturanPakaiData = {};

  // Proses header racikan untuk aturan pakai
  var $racikanHeaderRow = $tbody.find('tr').has('.aturan_pakai');
  $racikanHeaderRow.each(function() {
      var $aturanInput = $(this).find('.aturan_pakai');
      if ($aturanInput.length > 0) {
          var kd_racik = $aturanInput.attr('data-kode_brng');
          var aturan = $aturanInput.val();
          if (kd_racik && aturan !== undefined) {
              aturanPakaiData[kd_racik] = aturan;
          }
      }
  });

  $rows.each(function() {
      var stok = parseFloat($(this).attr('data-stok'));
      // var jml = parseFloat($(this).attr('data-jml'));
      var nama = $(this).attr('data-nama_brng');
      
      var kode_brng = $(this).find('.embalase').attr('data-kode_brng') || $(this).find('.kandungan_obat').attr('data-kode_brng');
      var embalaseVal = $(this).find('.embalase').val();
      var tuslahVal = $(this).find('.tuslah').val();
      var jumlahVal = $(this).find('.jumlah_obat').val();
      var kandunganVal = $(this).find('.kandungan_obat').val();
      var aturanPakaiVal = $(this).find('.aturan_pakai').val();

      var jml = parseFloat(jumlahVal);
      var kandungan = parseFloat(kandunganVal);

      if (isNaN(jml)) {
        // Cek jika ini baris racikan (parent)
        var jmlRacik = parseFloat($(this).closest('tbody').find('tr:first .jumlah_obat').val());
        if(!isNaN(jmlRacik) && !isNaN(kandungan)) {
             var kapasitas = parseFloat($(this).attr('data-kapasitas'));
             jml = Math.round((jmlRacik * kandungan) / kapasitas);
        } else {
             jml = parseFloat($(this).attr('data-jml'));
        }
      }
      if (isNaN(jml)) jml = 0;

      if(kode_brng) {
          if(embalaseVal !== undefined) embalaseData[kode_brng] = embalaseVal;
          if(tuslahVal !== undefined) tuslahData[kode_brng] = tuslahVal;
          if(jumlahVal !== undefined) jumlahData[kode_brng] = jml;
          if(kandunganVal !== undefined) kandunganData[kode_brng] = kandungan;
          if(aturanPakaiVal !== undefined) aturanPakaiData[kode_brng] = aturanPakaiVal;
      }

      if (isNaN(stok)) stok = 0;

      if (stok < jml) {
          valid = false;
          msg += "Stok " + nama + " tidak mencukupi (Stok: " + stok + ", Jml: " + jml + ")\n";
      }
  });

  if (!valid) {
      alert(msg);
      return false;
  }

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menvalidasi/menyerahkan data resep ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_resep: no_resep,
        no_rawat: no_rawat,
        tgl_peresepan: tgl_peresepan,
        jam_peresepan: jam_peresepan,
        jenis_racikan: jenis_racikan,
        penyerahan: penyerahan,
        embalase: JSON.stringify(embalaseData),
        tuslah: JSON.stringify(tuslahData),
        jumlah: JSON.stringify(jumlahData),
        kandungan: JSON.stringify(kandunganData),
        aturan_pakai: JSON.stringify(aturanPakaiData)
      } ,function(data) {
        console.log(data);
        var errValidasi = mlitePesanErrorValidasi(data);
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (!errValidasi && res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(!errValidasi && typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'apotek_ralan'
          }
          ws.send(JSON.stringify(payload));
        }
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        if (errValidasi) {
          // kegagalan validasi ditampilkan ke pengguna, bukan diam-diam
          $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
          "Validasi resep gagal. " + errValidasi +
          "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
          "</div>").show();
          return;
        }
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian rawat jalan telah disimpan!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      })
      .fail(function(xhr) {
        var errValidasi = mlitePesanErrorValidasi(xhr ? xhr.responseText : '');
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Validasi resep gagal" + (xhr && xhr.status ? " (HTTP " + xhr.status + ")" : "") + ". " + (errValidasi || 'koneksi ke server gagal') +
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_dokter", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusresep?t=' + mlite.token;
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
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'apotek_ralan'
          }
          ws.send(JSON.stringify(payload));
        }
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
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

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusobat?t=' + mlite.token;
  var kode_brng = $(this).attr("data-kode_brng");
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_peresepan");
  var jam = $(this).attr("data-jam_peresepan");
  var jml = $(this).attr("data-jml");

  console.log(kode_brng + ' ' + no_rawat + ' ' + tgl_perawatan + ' ' + jam);

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        kode_brng: kode_brng,
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam: jam, 
        jml: jml
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        console.log(data);
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'apotek_ralan'
          }
          ws.send(JSON.stringify(payload));
        }
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Obat telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Obat gagal dihapus!';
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
$("#rincian").on("click",".hapus_obat_racikan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/apotek_ralan/hapusobatracikan?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_peresepan");
  var jam = $(this).attr("data-jam_peresepan");
  var no_racik = $(this).attr("data-no_racik"); // Add this to HTML
  var jml = $(this).attr("data-jml");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        no_rawat: no_rawat,
        tgl_perawatan: tgl_perawatan,
        jam: jam,
        no_racik: no_racik,
        jml: jml
      } ,function(data) {

        // server mengirim HTML alert ketika penghapusan gagal (status tetap 200)
        if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
          $('#notif').html(data).show();
          return;
        }
        console.log(data);
        var res = data;
        try { if (typeof res === 'string') res = JSON.parse(res); } catch(e) { res = {}; }
        if (res && (res.status == 'success' || res.status == 'error')) {
          var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
          audio.play();
        }
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'apotek_ralan'
          }
          ws.send(JSON.stringify(payload));
        }
        var url = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Obat racikan telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      }).fail(function(xhr) {
        // permintaan ditolak server (mis. CSRF 403) atau error jaringan
        var pesan = 'Obat racikan gagal dihapus!';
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

$("#rincian").on("click", ".bayar_parsial_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var no_rawat = $(this).attr("data-no_rawat");
  if(!no_rawat) {
    no_rawat = $('input:hidden[name=no_rawat_parsial_obat]').val();
  }
  var metode = $('select[name=metode_parsial_obat]').val();
  var jumlah = $('input[name=jumlah_bayar_parsial_obat]').val();

  if(!jumlah || parseFloat(jumlah) <= 0) {
    alert('Nominal bayar masih kosong!');
    return;
  }

  var url = baseURL + '/apotek_ralan/bayarparsial?t=' + mlite.token;
  $.post(url, {
    no_rawat: no_rawat,
    metode: metode,
    jumlah_bayar: jumlah
  }, function(data) {
    var res = data;
    try {
      if (typeof data === 'string') {
        res = JSON.parse(data);
      }
    } catch (e) {
      res = {status: 'error', message: 'Respon tidak valid.'};
    }

    if (res.status === 'success' || res.status === 'error') {
      var audio = new Audio('{?=url()?}/assets/sound/' + res.status + '.mp3');
      audio.play();
    }

    if (res.status === 'success') {
      window.open(baseURL + '/apotek_ralan/notaparsial?show=kecil&pembayaran_id=' + res.pembayaran_id + '&t=' + mlite.token);
      var url2 = baseURL + '/apotek_ralan/rincian?t=' + mlite.token;
      $.post(url2, {no_rawat: no_rawat}, function(html) {
        $("#rincian").html(html).show();
      });
      $('input[name=jumlah_bayar_parsial_obat]').val('');
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      (res.message ? res.message : "Pembayaran parsial berhasil disimpan.")+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();
    } else {
      alert(res.message ? res.message : 'Gagal menyimpan pembayaran parsial.');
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
          $("#apotek_ralan #display").show().load(baseURL + '/apotek_ralan/display?t=' + mlite.token);
        }
      }
      if(output['action'] == 'permintaan_resep'){
        if(output['modul'] == 'dokter_ralan' || output['modul'] == 'dokter_ranap'){
          var audio = new Audio('{?=url()?}/assets/sound/alarm.mp3');
          audio.play();    
        }
      }
    }catch(e){
      console.log(e);
    }
  }
  
  
  koneksiWebsocket();

{/if}

// Variabel global untuk menampung data sementara dari tombol tambah item
var currentNoResep = "";
var currentNoRawat = "";
var currentTglPeresepan = "";
var currentJamPeresepan = "";
var currentTipe = "";
var currentNoRacik = "";
var currentJmlDr = "";

// Ketika tombol tambah item barang diklik
$("#rincian").on("click", ".tambah_item_barang", function(event){
    event.preventDefault();
    currentNoResep = $(this).attr("data-no_resep");
    currentNoRawat = $(this).attr("data-no_rawat");
    currentTglPeresepan = $(this).attr("data-tgl_peresepan");
    currentJamPeresepan = $(this).attr("data-jam_peresepan");
    currentTipe = $(this).attr("data-tipe");
    currentNoRacik = $(this).attr("data-no_racik");
    currentJmlDr = $(this).attr("data-jml_dr");
    
    console.log(currentNoRawat + ' ' + currentTipe);
    // Reset input pencarian dan tabel
    $("#cari_barang").val("");
    $("#tabel_cari_barang tbody").html("");
    
    // Tampilkan modal
    $("#modal_gudangbarang").modal("show");
    
    // Fokus ke input pencarian setelah modal tampil
    setTimeout(function(){
        $("#cari_barang").focus();
    }, 500);
});

// Ketika input pencarian barang di ketik
$(document).on("keyup", "#cari_barang", function(){
    var search = $(this).val();
    var baseURL = mlite.url + '/' + mlite.admin;
    
    if(search.length > 2){
        $.ajax({
            url: baseURL + '/apotek_ralan/ajax?show=databarang&nama_brng=' + encodeURIComponent(search) + '&t=' + mlite.token,
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                var html = "";
                if(data.length > 0){
                    $.each(data, function(i, item){
                        html += "<tr>";
                        html += "<td>" + item.kode_brng + "</td>";
                        html += "<td>" + item.nama_brng + "</td>";
                        html += "<td>" + item.stok + "</td>";
                        html += "<td>" + item.ralan + "</td>";
                        html += "<td><button class=\"btn btn-primary btn-xs pilih_barang_modal\" data-kode_brng='" + item.kode_brng + "' data-nama_brng='" + item.nama_brng + "'>Pilih</button></td>";
                        html += "</tr>";
                    });
                } else {
                    html = "<tr><td colspan='5' class='text-center'>Tidak ada data ditemukan</td></tr>";
                }
                $("#tabel_cari_barang tbody").html(html);
            }
        });
    }
});

// Ketika tombol pilih barang di modal diklik
$(document).on("click", ".pilih_barang_modal", function(){
    var kode_brng = $(this).attr("data-kode_brng");
    var nama_brng = $(this).attr("data-nama_brng");
    var embalase_item = $("#embalase_item").val();
    var tuslah_item = $("#tuslah_item").val();

    console.log(kode_brng + ' - ' + currentNoRawat);
    
    $("#modal_gudangbarang").modal("hide");
    
    if(currentTipe == 'racikan') {
        bootbox.prompt({
            title: "Masukkan Kandungan (mg/ml/tab)",
            inputType: 'number',
            callback: function (kandungan) {
                if(kandungan != null && kandungan != ""){
                    var baseURL = mlite.url + '/' + mlite.admin;
                    var url = baseURL + '/apotek_ralan/tambahitemresep?t=' + mlite.token;
                    
                    $.post(url, {
                        no_resep: currentNoResep,
                        no_rawat: currentNoRawat,
                        tgl_peresepan: currentTglPeresepan,
                        jam_peresepan: currentJamPeresepan,
                        kode_brng: kode_brng,
                        kandungan: kandungan,
                        tipe: 'racikan',
                        no_racik: currentNoRacik,
                        jml_dr: currentJmlDr,
                        embalase: embalase_item,
                        tuslah: tuslah_item
                    }, function(data) {
                        console.log(data);
                        $('#modal_gudangbarang').remove();
                        $('.modal-backdrop').remove();
                        $('body').removeClass('modal-open');
                        
                        var result = (typeof data === 'string') ? JSON.parse(data) : data;
                        
                        var $btn = $('button[data-no_resep="' + currentNoResep + '"][data-no_racik="' + currentNoRacik + '"][data-tipe="racikan"]');
                        var $tbody = $btn.closest('tbody.resep-group');
                        
                        var totalHarga = parseFloat(result.total_harga !== undefined ? result.total_harga : result.ralan);
                        var formattedRalan = isNaN(totalHarga) ? '0' : totalHarga.toLocaleString('id-ID');
                        
                        var newRow = '<tr class="item-row" data-nama_brng="' + result.nama_brng + '" data-stok="999" data-jml="' + result.jml + '" data-kandungan="' + result.kandungan + '" data-kapasitas="' + result.kapasitas + '" data-ralan="' + result.ralan + '">' +
                            '<td>' + result.nama_brng + '</td>' +
                            '<td><input type="number" class="form-control input-sm kandungan_obat" data-kode_brng="' + result.kode_brng + '" value="' + result.kandungan + '" style="width: 100px;"></td>' +
                            '<td><span class="jml_obat_display">' + result.jml + '</span></td>' +
                            '<td><input type="text" class="form-control input-sm embalase" data-kode_brng="' + result.kode_brng + '" value="' + result.embalase + '" style="width: 80px;"></td>' +
                            '<td><input type="text" class="form-control input-sm tuslah" data-kode_brng="' + result.kode_brng + '" value="' + result.tuslah + '" style="width: 80px;"></td>' +
                            '<td>Rp. <span class="pull-right total_harga_display">' + formattedRalan + '</span></td>' +
                            '</tr>';
                            
                        $tbody.append(newRow);
                        
                        // Trigger input event to update totals if necessary
                        $tbody.find('.kandungan_obat').trigger('input');
                        
                        $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                        "Item obat racikan berhasil ditambahkan!"+
                        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                        "</div>").show();
                    });
                }
            }
        });
    } else {
        bootbox.prompt({
            title: "Masukkan Jumlah " + nama_brng,
            inputType: 'number',
            callback: function (jml) {
                if(jml != null && jml != ""){
                    bootbox.prompt({
                        title: "Masukkan Aturan Pakai",
                        callback: function (aturan_pakai) {
                            if(aturan_pakai != null){
                                var baseURL = mlite.url + '/' + mlite.admin;
                                var url = baseURL + '/apotek_ralan/tambahitemresep?t=' + mlite.token;
                                
                                $.post(url, {
                                    no_resep: currentNoResep,
                                    no_rawat: currentNoRawat,
                                    tgl_peresepan: currentTglPeresepan,
                                    jam_peresepan: currentJamPeresepan,
                                    kode_brng: kode_brng,
                                    jml: jml,
                                    aturan_pakai: aturan_pakai,
                                    tipe: 'nonracikan',
                                    embalase: embalase_item,
                                    tuslah: tuslah_item
                                }, function(data) {
                                    console.log(data);
                                    // hapus modal sebelumnya jika ada
                                    $('#modal_gudangbarang').remove();
                                    $('.modal-backdrop').remove();
                                    $('body').removeClass('modal-open');
                                    
                                    var result = (typeof data === 'string') ? JSON.parse(data) : data;
                                    
                                    // Cari tbody target berdasarkan tombol tambah yang diklik
                                    var $btn = $('button[data-no_resep="' + currentNoResep + '"][data-tipe="nonracikan"]');
                                    var $tbody = $btn.closest('tbody.resep-group');
    
                                    // Buat baris baru
                                    var totalHarga = parseFloat(result.total_harga !== undefined ? result.total_harga : result.ralan);
                                    var formattedRalan = isNaN(totalHarga) ? '0' : totalHarga.toLocaleString('id-ID');
    
                                    var newRow = '<tr class="item-row" data-nama_brng="' + result.nama_brng + '" data-stok="999" data-jml="' + result.jml + '" data-ralan="' + result.ralan + '">' +
                                        '<td>' + result.nama_brng + '</td>' +
                                        '<td><input type="number" class="form-control input-sm jumlah_obat" data-kode_brng="' + result.kode_brng + '" value="' + result.jml + '" style="width: 50px;"></td>' +
                                        '<td>' + result.aturan_pakai + ' <button type="button" class="btn btn-danger btn-xs cetak_etiket" data-kode_brng="' + result.kode_brng + '" data-no_rawat="' + currentNoRawat + '" data-tgl_peresepan="' + currentTglPeresepan + '" data-jam_peresepan="' + currentJamPeresepan + '" data-tipe="nonracikan"><i class="fa fa-print"></i></button> <button type="button" class="btn btn-danger btn-xs hapus_obat" data-kode_brng="' + result.kode_brng + '" data-no_rawat="' + currentNoRawat + '" data-tgl_peresepan="' + currentTglPeresepan + '" data-jam_peresepan="' + currentJamPeresepan + '" data-jml="' + result.jml + '"><i class="fa fa-trash"></i></button></td>' +
                                        '<td><input type="text" class="form-control input-sm embalase" data-kode_brng="' + result.kode_brng + '" value="' + result.embalase + '" style="width: 80px;"></td>' +
                                        '<td><input type="text" class="form-control input-sm tuslah" data-kode_brng="' + result.kode_brng + '" value="' + result.tuslah + '" style="width: 80px;"></td>' +
                                        '<td>Rp. <span class="pull-right total_harga_display">' + formattedRalan + '</span></td>' +
                                        '</tr>';
                                        
                                    $tbody.append(newRow);
                                    
                                    // Tampilkan notifikasi
                                    $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
                                    "Item obat berhasil ditambahkan!"+
                                    "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
                                    "</div>").show();
                                });
                            }
                        }
                    });
                }
            }
        });
    }
});

// Update jumlah obat racikan saat jumlah racik atau kandungan berubah
$(document).on('input', '.jumlah_obat, .kandungan_obat, .embalase, .tuslah', function() {
    var $tbody = $(this).closest('tbody.resep-group');
    
    // Cek apakah ini baris racikan dengan mengecek keberadaan input kandungan
    if($tbody.find('.kandungan_obat').length > 0) {
        // Ambil jumlah racikan. Kita gunakan .first() karena .jumlah_obat ada di header racikan
        var jmlRacik = parseFloat($tbody.find('.jumlah_obat').val()) || 0;
        
        $tbody.find('tr.item-row').each(function() {
            var $row = $(this);
            var kandungan = parseFloat($row.find('.kandungan_obat').val()) || 0;
            var kapasitas = parseFloat($row.attr('data-kapasitas')) || 0;
            var ralan = parseFloat($row.attr('data-ralan')) || 0;
            
            var jmlBaru = 0;
            // Pastikan kapasitas valid untuk menghindari pembagian dengan nol
            // Dan pastikan input valid (jmlRacik > 0 dan kandungan > 0)
            if (kapasitas > 0 && jmlRacik > 0 && kandungan > 0) {
                // Rumus: (jml_dr * kandungan) / kapasitas
                jmlBaru = (jmlRacik * kandungan) / kapasitas;
                // Pembulatan 1 desimal
                jmlBaru = Math.round(jmlBaru * 10) / 10;
            }
            
            // Tampilkan jumlah baru
            $row.find('.jml_obat_display').text(jmlBaru);
            
            // Update atribut data-jml untuk keperluan validasi/pengiriman data
            $row.attr('data-jml', jmlBaru);
            
            // Update total harga per obat
            var embalase = parseFloat($row.find('.embalase').val()) || 0;
            var tuslah = parseFloat($row.find('.tuslah').val()) || 0;
            var totalHarga = (jmlBaru * ralan) + embalase + tuslah;
            var formattedHarga = totalHarga.toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            $row.find('.total_harga_display').text(formattedHarga);
        });

        // Hitung total biaya obat racikan
        var totalBiayaRacikan = 0;
        $tbody.find('tr.item-row').each(function() {
            var ralan = parseFloat($(this).attr('data-ralan')) || 0;
            var jml = parseFloat($(this).attr('data-jml')) || 0;
            var embalase = parseFloat($(this).find('.embalase').val()) || 0;
            var tuslah = parseFloat($(this).find('.tuslah').val()) || 0;
            totalBiayaRacikan += (ralan * jml) + embalase + tuslah;
        });
        
        var formattedTotalBiaya = totalBiayaRacikan.toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        $tbody.closest('table').find('.total_biaya_racikan_display').text(formattedTotalBiaya);
    }
});

// Buka layanan obat otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'apotek_ralan') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  var baseURL = mlite.url + '/' + mlite.admin;

  $('input:text[name=no_rawat]').val(noRawat);
  $('input:text[name=no_rkm_medis]').val($manage.data('auto-no-rkm-medis') || '');
  $('input:text[name=nm_pasien]').val($manage.data('auto-nm-pasien') || '');
  $('#display').hide();
  $('#notif').hide();

  $.post(baseURL + '/apotek_ralan/rincian?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#modal_gudangbarang').remove();
    $('.modal-backdrop').remove();
    $('body').removeClass('modal-open');
    $('#form_rincian').show();
    $('#rincian').html(data).show();
  });
});
{/if}
