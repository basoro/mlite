// sembunyikan form dan notif
$("#form_rincian").hide();
$("#form_soap").hide();
$("#form_sep").hide();
$("#histori_pelayanan").hide();
$("#notif").hide();
$('#provider').hide();
$('#aturan_pakai').hide();
$('#daftar_racikan').hide();
$("#info_tambahan").hide();
$("#form_kontrol").hide();
$("#triase_igd").hide();

// Inisialisasi jam_rawat saat halaman dibuka
$(function(){
  var baseURL = mlite.url + '/' + mlite.admin;
  var $jr = $('input:text[name=jam_rawat]').last();
  if ($jr.length) {
    $jr.focus();
    if (!$jr.val()) {
      $.post(baseURL + '/dokter_igd/cekwaktu?t=' + mlite.token, {}, function(data){
        $jr.val(data);
      });
    }
  }
});

$("#display").on("click",".riwayat_perawatan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rkm_medis = $(this).attr("data-no_rkm_medis");
  window.open(baseURL + '/pasien/riwayatperawatan/' + no_rkm_medis + '?t=' + mlite.token);
});

$('#manage').on('click', '#submit_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/dokter_igd/display?t=' + mlite.token;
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
    $('.periode_rawat_jalan').datetimepicker('remove');
  });

});

$('#manage').on('click', '#belum_periode_rawat_jalan', function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url    = baseURL + '/dokter_igd/display?t=' + mlite.token;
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
  var url    = baseURL + '/dokter_igd/display?t=' + mlite.token;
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
  var url    = baseURL + '/dokter_igd/display?t=' + mlite.token;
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

    var url = baseURL + '/dokter_igd/savesoap?t=' + mlite.token;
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
    spo2 : spo2,
    stts_daftar : stts_daftar,
    kasus_poli : kasus_poli
    };

    var afterSave = function(data) {
      // tampilkan data
      $("#display").hide();
      var url = baseURL + '/dokter_igd/soap?t=' + mlite.token;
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

    if (window.RmeSoapRevision) {
      RmeSoapRevision.saveSoap('dokter_igd', url, soapPayload, afterSave);
    } else {
      $.post(url, soapPayload, afterSave);
    }
  {/if}

});

$("#form_soap").on("click",".resume", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat = $('input:text[name=no_rawat]').val().replace(/\//g, '');

  var loadURL =  baseURL + '/dokter_igd/resume/' + no_rawat + '?t=' + mlite.token;

  var modal = $('#eresepModal');
  var modalContent = $('#eresepModal .modal-content');

  modal.off('show.bs.modal');
  modal.on('show.bs.modal', function () {
      modalContent.load(loadURL);
  }).modal();
  return false;
});

// JavaScript handlers untuk Assessment IGD
$(document).ready(function() {
  
  // Handler untuk form assessment
  $(document).on('submit', '#form_assessment', function(e) {
    e.preventDefault();
    
    var baseURL = mlite.url + '/' + mlite.admin;
    var formData = $(this).serialize();
    
    $.ajax({
      url: baseURL + '/dokter_igd/medisigd?t=' + mlite.token,
      type: 'POST',
      data: formData,
      dataType: 'json',
      success: function(response) {
        if(response.status === 'success') {
          $('#assessmentModal').modal('hide');
          alert('Data assessment berhasil disimpan!');
        } else {
          alert('Gagal menyimpan data assessment: ' + (response.message || 'Unknown error'));
        }
      },
      error: function(xhr, status, error) {
        alert('Terjadi kesalahan saat menyimpan data assessment!');
        console.error('Error:', error);
      }
    });
  });
  
  // Handler untuk dropdown anamnesis
  $(document).on('change', 'select[name="anamnesis"]', function() {
    var hubunganField = $('input[name="hubungan"]');
    if($(this).val() === 'Autoanamnesis') {
      hubunganField.val('Pasien').prop('readonly', true);
    } else {
      hubunganField.val('').prop('readonly', false);
    }
  });
  
  // Handler untuk auto-fill vital signs dari pemeriksaan ralan
  $(document).on('click', '#auto_fill_vital', function() {
    var no_rawat = $('input[name="no_rawat"]').val();
    var baseURL = mlite.url + '/' + mlite.admin;
    
    $.ajax({
      url: baseURL + '/dokter_igd/getvitalsigns?t=' + mlite.token,
      type: 'POST',
      data: {no_rawat: no_rawat},
      dataType: 'json',
      success: function(data) {
        if(data) {
          if(data.td) $('input[name="td"]').val(data.td);
          if(data.nadi) $('input[name="nadi"]').val(data.nadi);
          if(data.rr) $('input[name="rr"]').val(data.rr);
          if(data.suhu) $('input[name="suhu"]').val(data.suhu);
          if(data.spo) $('input[name="spo"]').val(data.spo);
          if(data.bb) $('input[name="bb"]').val(data.bb);
          if(data.tb) $('input[name="tb"]').val(data.tb);
          if(data.kesadaran) $('select[name="kesadaran"]').val(data.kesadaran);
          if(data.gcs) $('input[name="gcs"]').val(data.gcs);
        }
      },
      error: function() {
        console.log('Gagal mengambil data vital signs');
      }
    });
  });
  
  // Handler untuk validasi form
  $(document).on('blur', 'input[name="td"]', function() {
    var td = $(this).val();
    if(td && !td.match(/^\d{2,3}\/\d{2,3}$/)) {
      alert('Format tekanan darah harus seperti: 120/80');
      $(this).focus();
    }
  });
    
  // Handler untuk numeric input validation
  $(document).on('keypress', 'input[name="nadi"], input[name="rr"], input[name="suhu"], input[name="spo"], input[name="bb"], input[name="tb"]', function(e) {
    // Allow: backspace, delete, tab, escape, enter, decimal point
    if ($.inArray(e.keyCode, [46, 8, 9, 27, 13, 110, 190]) !== -1 ||
        // Allow: Ctrl+A, Ctrl+C, Ctrl+V, Ctrl+X
        (e.keyCode === 65 && e.ctrlKey === true) ||
        (e.keyCode === 67 && e.ctrlKey === true) ||
        (e.keyCode === 86 && e.ctrlKey === true) ||
        (e.keyCode === 88 && e.ctrlKey === true) ||
        // Allow: home, end, left, right
        (e.keyCode >= 35 && e.keyCode <= 39)) {
      return;
    }
    // Ensure that it is a number and stop the keypress
    if ((e.shiftKey || (e.keyCode < 48 || e.keyCode > 57)) && (e.keyCode < 96 || e.keyCode > 105)) {
      e.preventDefault();
    }
  });
  
  // Handler untuk textarea auto-resize
  $(document).on('input', 'textarea', function() {
    this.style.height = 'auto';
    this.style.height = (this.scrollHeight) + 'px';
  });
  
  // Handler untuk reset form
  $(document).on('click', '#reset_assessment', function() {
    if(confirm('Apakah Anda yakin ingin mereset form ini?')) {
      $('#form_assessment')[0].reset();
      // Reset anamnesis hubungan
      $('input[name="hubungan"]').prop('readonly', false);
    }
  });
  
});

// Function untuk format tanggal
function formatTanggal(tanggal) {
  var date = new Date(tanggal);
  var day = String(date.getDate()).padStart(2, '0');
  var month = String(date.getMonth() + 1).padStart(2, '0');
  var year = date.getFullYear();
  var hours = String(date.getHours()).padStart(2, '0');
  var minutes = String(date.getMinutes()).padStart(2, '0');
  
  return day + '/' + month + '/' + year + ' ' + hours + ':' + minutes;
}

// Function untuk validasi form assessment
function validateAssessmentForm() {
  var isValid = true;
  var requiredFields = ['keluhan_utama', 'rps', 'rpk', 'rpo', 'keadaan', 'kesadaran', 'diagnosis'];
  
  requiredFields.forEach(function(field) {
    var element = $('[name="' + field + '"]');
    if(!element.val() || element.val().trim() === '') {
      element.addClass('error');
      isValid = false;
    } else {
      element.removeClass('error');
    }
  });
  
  if(!isValid) {
    alert('Mohon lengkapi semua field yang wajib diisi!');
  }
  
  return isValid;
}


// ketika tombol hapus ditekan
$("#soap").on("click",".edit_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var no_rawat        = $(this).attr("data-no_rawat");
  var tgl_perawatan   = $(this).attr("data-tgl_perawatan");
  var jam_rawat       = $(this).attr("data-jam_rawat");
  // Tandai mode koreksi (kunci tanggal/jam & tampilkan alasan bila perlu).
  if (window.RmeSoapRevision) {
    RmeSoapRevision.enterEdit($(this), 'dokter_igd');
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

// ketika tombol hapus ditekan
$("#soap").on("click",".hapus_soap", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/dokter_igd/hapussoap?t=' + mlite.token;
  var no_rawat = $(this).attr("data-no_rawat");
  var tgl_perawatan = $(this).attr("data-tgl_perawatan");
  var jam_rawat = $(this).attr("data-jam_rawat");

  // Batalkan sebagai VOID berjejak audit, bukan DELETE permanen.
  if (window.RmeSoapRevision) {
    RmeSoapRevision.voidSoap($(this), 'dokter_igd', url, function() {
      var reloadUrl = baseURL + '/dokter_igd/soap?t=' + mlite.token;
      $.post(reloadUrl, {no_rawat: no_rawat}, function(data) {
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
        var url = baseURL + '/dokter_igd/soap?t=' + mlite.token;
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

  var url = baseURL + '/dokter_igd/savekontrol?t=' + mlite.token;
  $.post(url, {no_rawat : no_rawat,
  no_rkm_medis   : no_rkm_medis,
  tanggal_rujukan       : tanggal_rujukan,
  tanggal_datang  : tanggal_datang,
  diagnosa : diagnosa,
  terapi  : terapi,
  alasan1      : alasan1,
  rtl1          : rtl1
  }, function(data) {
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/dokter_igd/kontrol?t=' + mlite.token;
    $.post(url, {no_rkm_medis : no_rkm_medis,
    }, function(data) {
      // tampilkan data
      $("#kontrol").html(data).show();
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

// tombol batal diklik
$("#form_rincian").on("click", "#selesai", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $('#aturan_pakai').hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").hide();
  $("#form_kontrol").hide();
  $("#kontrol").hide();
  $("#surat_kontrol").hide();
});

// tombol batal diklik
$("#form_soap").on("click", "#selesai_soap", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $('#aturan_pakai').hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").hide();
  $("#form_kontrol").hide();
  $("#kontrol").hide();
  $("#surat_kontrol").hide();
});

// tombol batal diklik
$("#form_kontrol").on("click", "#selesai_kontrol", function(event){
  bersih();
  $("#form_rincian").hide();
  $("#form_soap").hide();
  $("#form").show();
  $("#display").show();
  $("#rincian").hide();
  $("#soap").hide();
  $('#aturan_pakai').hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").hide();
  $("#form_kontrol").hide();
  $("#kontrol").hide();
  $("#surat_kontrol").hide();
});

// ketika inputbox pencarian diisi
$('input:text[name=layanan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/layanan?t=' + mlite.token;
  var layanan = $('input:text[name=layanan]').val();

  if(layanan!="") {
      $.post(url, {layanan: layanan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#layanan").html(data).show();
        $("#obat").hide();
        $("#racikan").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('input:text[name=obat]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/obat?t=' + mlite.token;
  var obat = $('input:text[name=obat]').val();

  if(obat!="") {
      $.post(url, {obat: obat} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#obat").html(data).show();
        $("#layanan").hide();
        $("#racikan").hide();
        $("#radiologi").hide();
        $("#laboratorium").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('input:text[name=racikan]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/racikan?t=' + mlite.token;
  var racikan = $('input:text[name=racikan]').val();

  if(racikan!="") {
      $.post(url, {racikan: racikan} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#racikan").html(data).show();
        $("#layanan").hide();
        $("#obat").hide();
        $("#radiologi").hide();
        $("#laboratorium").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('.nama_brng').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/obatracikan?t=' + mlite.token;
  var obat = $('.nama_brng').val();

  if(obat!="") {
      $.post(url, {obat: obat} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#obat_racikan").html(data).show();
        $("#layanan").hide();
        $("#racikan").hide();
        $("#radiologi").hide();
        $("#laboratorium").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('input:text[name=laboratorium]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/laboratorium?t=' + mlite.token;
  var laboratorium = $('input:text[name=laboratorium]').val();

  if(laboratorium!="") {
      $.post(url, {laboratorium: laboratorium} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#laboratorium").html(data).show();
        $("#layanan").hide();
        $("#obat").hide();
        $("#racikan").hide();
        $("#radiologi").hide();
      });
  }

});
// end pencarian

// ketika inputbox pencarian diisi
$('input:text[name=radiologi]').on('input',function(e){
  var baseURL = mlite.url + '/' + mlite.admin;
  var url    = baseURL + '/dokter_igd/radiologi?t=' + mlite.token;
  var radiologi = $('input:text[name=radiologi]').val();

  if(radiologi!="") {
      $.post(url, {radiologi: radiologi} ,function(data) {
      // tampilkan data yang sudah di perbaharui
        $("#radiologi").html(data).show();
        $("#layanan").hide();
        $("#obat").hide();
        $("#laboratorium").hide();
        $("#racikan").hide();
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
  $('#racikan').hide();
  $("#laboratorium").hide();
  $("#radiologi").hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").hide();
});

// ketika baris data diklik
$("#obat").on("click", ".pilih_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kode_brng = $(this).attr("data-kode_brng");
  var nama_brng = $(this).attr("data-nama_brng");
  var biaya = $(this).attr("data-dasar");
  var stok = parseFloat($(this).attr("data-stok"));
  var stokminimal = parseFloat($(this).attr("data-stokminimal"));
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
  $('#racikan').hide();
  $("#laboratorium").hide();
  $("#radiologi").hide();
  $('#daftar_racikan').hide();
  $('#aturan_pakai').show();
  $("#info_tambahan").hide();
});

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
  $("#laboratorium").hide();
  $("#radiologi").hide();
  $('#aturan_pakai').show();
  $('#daftar_racikan').show();
  $("#info_tambahan").hide();
});

// ketika baris data diklik
$("#obat_racikan").on("click", ".pilih_obat_racikan", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();

  var kode_brng = $(this).attr("data-kode_brng");
  var nama_brng = $(this).attr("data-nama_brng");
  var biaya = $(this).attr("data-dasar");
  var stok = parseFloat($(this).attr("data-stok"));

  if(stok < 1) {
    alert('Stok obat ' + nama_brng + ' tidak mencukupi.');
    $('input:hidden[name=kode_brng]').val();
    $('input:text[name=nama_brng]').val();
    $('input:text[name=biaya]').val();
  } else {
    $('input:hidden[name=kode_brng]').val(kode_brng);
    $('input:text[name=nama_brng]').val(nama_brng);
    $('input:text[name=biaya]').val(biaya);
  }

  $('#obat').hide();
  $('#racikan').hide();
  $("#laboratorium").hide();
  $("#radiologi").hide();
  //$('#daftar_racikan').hide();
  $('#aturan_pakai').show();
  $("#info_tambahan").hide();
});

// ketika baris data diklik
$("#laboratorium").on("click", ".pilih_laboratorium", function(event){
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
  $('#racikan').hide();
  $("#laboratorium").hide();
  $("#radiologi").hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").show();
});

// ketika baris data diklik
$("#radiologi").on("click", ".pilih_radiologi", function(event){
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
  $('#racikan').hide();
  $("#laboratorium").hide();
  $("#radiologi").hide();
  $('#daftar_racikan').hide();
  $("#info_tambahan").show();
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
  var nama_racik      = $('input:text[name=nama_racik]').val();
  var keterangan      = $('textarea[name=keterangan]').val();
  var kode_brng       = JSON.stringify($('select[name=kode_brng]').serializeArray());
  var kandungan       = JSON.stringify($('input:text[name=kandungan]').serializeArray());
  var diagnosa_klinis = $('input:text[name=diagnosa_klinis]').val();
  var informasi_tambahan = $('textarea[name=informasi_tambahan]').val();

  var url = baseURL + '/dokter_igd/savedetail?t=' + mlite.token;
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
  nama_racik     : nama_racik,
  keterangan     : keterangan,
  kode_brng      : kode_brng,
  kandungan      : kandungan,
  informasi_tambahan : informasi_tambahan,
  diagnosa_klinis      : diagnosa_klinis
  }, function(data) {
    // server mengirim HTML alert ketika penyimpanan gagal (status tetap 200)
    if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
      $('#notif').html(data).show();
      return;
    }
    // tampilkan data
    $("#display").hide();
    var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
    $.post(url, {no_rawat : no_rawat,
    }, function(data) {
      // tampilkan data
      $("#rincian").html(data).show();
    });
    $.post(baseURL + '/dokter_igd/cekwaktu?t=' + mlite.token, {
    } ,function(data) {
      $("#form_rincian #rincian_jam_reg").val(data);
      $('input:text[name=jam_rawat]').last().val(data).focus();
    });
    $('input:hidden[name=kd_jenis_prw]').val("");
    $('input:text[name=nm_perawatan]').val("");
    $('input:hidden[name=kat]').val("");
    $('input:text[name=biaya]').val("");
    $('input:text[name=diagnosa_klinis]').val("");
    $('#informasi_tambahan').val("");
    $('input:text[name=nama_provider]').val("");
    $('input:text[name=nama_provider2]').val("");
    $('input:text[name=kode_provider]').val("");
    $('input:text[name=kode_provider2]').val("");
    $('input:text[name=racikan]').val("");
    $('input:text[name=nama_racik]').val("");
    $('#kode_brng').val("");
    $('#keterangan').val("");
    $('input:text[name=kandungan]').val("");
    $('.row_racikan').remove();
    $('input:text[name=jam_rawat]').last().val("");
    // peringatan master obat (mis. kapasitas 0) dari server menggantikan notif sukses
    $('#notif').html((typeof data === 'string' && data.indexOf('alert-warning') !== -1) ? data : "<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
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
  var url = baseURL + '/dokter_igd/hapusdetail?t=' + mlite.token;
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
        var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_permintaan_lab", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/dokter_igd/hapuspermintaanlab?t=' + mlite.token;
  var noorder = $(this).attr("data-noorder");
  var no_rawat = $(this).attr("data-no_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        noorder: noorder,
        no_rawat: no_rawat
      } ,function(data) {
        var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_permintaan_rad", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/dokter_igd/hapuspermintaanrad?t=' + mlite.token;
  var noorder = $(this).attr("data-noorder");
  var no_rawat = $(this).attr("data-no_rawat");

  // tampilkan dialog konfirmasi
  bootbox.confirm("Apakah Anda yakin ingin menghapus data ini?", function(result){
    // ketika ditekan tombol ok
    if (result){
      // mengirimkan perintah penghapusan
      $.post(url, {
        noorder: noorder,
        no_rawat: no_rawat
      } ,function(data) {
        var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
});

// ketika tombol hapus ditekan
$("#rincian").on("click",".hapus_resep_obat", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/dokter_igd/hapusresep?t=' + mlite.token;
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
        var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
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
  var url = baseURL + '/dokter_igd/hapusresep?t=' + mlite.token;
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
        var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
        $.post(url, {no_rawat : no_rawat,
        }, function(data) {
          // tampilkan data
          $("#rincian").html(data).show();
        });
        $('#notif').html("<div class=\"alert alert-danger alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
        "Data rincian IGD telah dihapus!"+
        "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
        "</div>").show();
      });
    }
  });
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

// ketika tombol hapus ditekan
$("#rincian").on("click",".copy_resep", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url = baseURL + '/dokter_igd/copyresep?t=' + mlite.token;
  var no_resep  = $(this).attr("data-no_resep");

  $.post(url, {no_resep: no_resep} ,function(data) {
    // tampilkan data
    $("#display_copy_resep").html(data).show();
  });

});

// ketika tombol hapus ditekan
$("#rincian").on("click","#simpan_copy_resep", function(event){
//$('form').on('submit', function(event){
  //alert('submit copy');
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  var url_save = baseURL + '/dokter_igd/savecopyresep?t=' + mlite.token;
  var url = baseURL + '/dokter_igd/rincian?t=' + mlite.token;
  var no_rawat = $('input:text[name=no_rawat]').val();
  var tgl_perawatan   = $('input:text[name=tgl_perawatan]').val();
  var jam_rawat       = $('input:text[name=jam_reg]').val();
  var kode_brng       = JSON.stringify($('input:hidden[name=kode_brng_copyresep]').serializeArray());
  var jml       = JSON.stringify($('input:text[name=jml_copyresep]').serializeArray());
  var aturan_pakai       = JSON.stringify($('input:text[name=aturan_copyresep]').serializeArray());

  // Racikan Data
  var nama_racik = JSON.stringify($('input:hidden[name=nama_racik_copyresep]').serializeArray());
  var kd_racik = JSON.stringify($('input:hidden[name=kd_racik_copyresep]').serializeArray());
  var keterangan = JSON.stringify($('input:hidden[name=keterangan_copyresep]').serializeArray());
  var no_racik = JSON.stringify($('input:hidden[name=no_racik_copyresep]').serializeArray());
  var jml_dr = JSON.stringify($('input:text[name=jml_dr_copyresep]').serializeArray());
  var aturan_pakai_racik = JSON.stringify($('input:text[name=aturan_pakai_copyresep]').serializeArray());

  var data = {
    no_rawat : no_rawat,
    tgl_perawatan : tgl_perawatan,
    jam_rawat : jam_rawat,
    kode_brng : kode_brng,
    jml : jml,
    aturan_pakai : aturan_pakai,
    nama_racik: nama_racik,
    kd_racik: kd_racik,
    keterangan: keterangan,
    no_racik: no_racik,
    jml_dr: jml_dr,
    aturan_pakai_racik: aturan_pakai_racik
  };

  // Add dynamic racikan details
  $('input:hidden[name^="no_racik_copyresep"]').each(function() {
      var nr = $(this).val();
      data['kode_brng_racikan_' + nr] = JSON.stringify($('input:hidden[name="kode_brng_racikan_copyresep_' + nr + '"]').serializeArray());
      data['jml_racikan_' + nr] = JSON.stringify($('input:text[name="jml_racikan_copyresep_' + nr + '"]').serializeArray());
      data['p1_' + nr] = JSON.stringify($('input:hidden[name="p1_copyresep_' + nr + '"]').serializeArray());
      data['p2_' + nr] = JSON.stringify($('input:hidden[name="p2_copyresep_' + nr + '"]').serializeArray());
  });

  $.post(url_save, data, function(data) {
    // server mengirim HTML alert ketika penyimpanan gagal (status tetap 200)
    if (typeof data === 'string' && data.indexOf('alert-danger') !== -1) {
      $('#notif').html(data).show();
      return;
    }
    //alert(data);
    //if(data == 'ErrorError') {
    //  alert('Stok tidak mencukupi pada satu atau lebih obat.');
    //} else {
      $.post(url, {no_rawat : no_rawat,
      }, function(data) {
        // tampilkan data
        $("#rincian").html(data).show();
      });
      $('#notif').html("<div class=\"alert alert-success alert-dismissible fade in\" role=\"alert\" style=\"border-radius:0px;margin-top:-15px;\">"+
      "Data pasien telah disimpan!"+
      "<button type=\"button\" class=\"close\" data-dismiss=\"alert\" aria-label=\"Close\">&times;</button>"+
      "</div>").show();

    //}
  }).fail(function(xhr) {
    // permintaan ditolak server (mis. CSRF 403) atau error jaringan
    var pesan = 'Resep gagal disimpan!';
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
  $('input:text[name=racikan]').val("");
  $('input:text[name=nama_racik]').val("");
  $('#kode_brng').val("");
  $('#keterangan').val("");
  $('input:text[name=kandungan]').val("");
  $('input:text[name=nm_perawatan]').val("");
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

$(document).ready(function () {
  var strip_tags = function(str) {
    return (str + '').replace(/<\/?[^>]+(>|$)/g, '')
  };
  var truncate_string = function(str, chars) {
    if ($.trim(str).length <= chars) {
      return str;
    } else {
      return $.trim(str.substr(0, chars)) + '...';
    }
  };
  $('select').selectator('destroy');
  $('.databarang_ajax').selectator({
    labels: {
      search: 'Cari obat...'
    },
    load: function (search, callback) {
      if (search.length < this.minSearchLength) return callback();
      $.ajax({
        url: '{?=url()?}/{?=ADMIN?}/dokter_igd/ajax?show=databarang&nama_brng=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
        type: 'GET',
        dataType: 'json',
        success: function(data) {
          callback(data.slice(0, 100));
          // console.log(data);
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
  $('.master_aturan_pakai').selectator({
    labels: {
      search: 'Cari aturan pakai...'
    },
    load: function (search, callback) {
      if (search.length < this.minSearchLength) return callback();
      $.ajax({
        url: '{?=url()?}/{?=ADMIN?}/dokter_igd/ajax?show=aturan_pakai&aturan=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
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
    valueField: 'aturan',
    textField: 'aturan'
  });
  $('.jns_perawatan').selectator({
    labels: {
      search: 'Cari perawatan...'
    },
    load: function (search, callback) {
      if (search.length < this.minSearchLength) return callback();
      $.ajax({
        url: '{?=url()?}/{?=ADMIN?}/dokter_igd/ajax?show=jns_perawatan&nm_perawatan=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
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
    valueField: 'kd_jenis_prw',
    textField: 'nm_perawatan'
  });
  $('.jns_perawatan_lab_ajax').selectator({
    labels: {
      search: 'Cari perawatan lab...'
    },
    load: function (search, callback) {
      if (search.length < this.minSearchLength) return callback();
      $.ajax({
        url: '{?=url()?}/{?=ADMIN?}/dokter_igd/ajax?show=jns_perawatan_lab&nm_perawatan=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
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
    valueField: 'kd_jenis_prw',
    textField: 'nm_perawatan'
  });
  $('.jns_perawatan_rad_ajax').selectator({
    labels: {
      search: 'Cari perawatan radiologi...'
    },
    load: function (search, callback) {
      if (search.length < this.minSearchLength) return callback();
      $.ajax({
        url: '{?=url()?}/{?=ADMIN?}/dokter_igd/ajax?show=jns_perawatan_radiologi&nm_perawatan=' + encodeURIComponent(search) + '&t={?=$_SESSION['token']?}',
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
    valueField: 'kd_jenis_prw',
    textField: 'nm_perawatan'
  });
  $('select').selectator();
});

$("#form_soap").on("click","#jam_rawat", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/dokter_igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#jam_rawat").val(data);
    });
});

$("#form_rincian").on("click","#jam_reg", function(event){
    var baseURL = mlite.url + '/' + mlite.admin;
    var url = baseURL + '/dokter_igd/cekwaktu?t=' + mlite.token;
    $.post(url, {
    } ,function(data) {
      $("#form_rincian #jam_reg").val(data);
    });
});

// ===== TRIASE IGD HANDLERS =====

// Handler untuk tombol kembali dari triase
$("#triase_igd").on("click", "#btn_kembali_triase", function(event){
  event.preventDefault();
  $("#triase_igd").hide();
  $("#display").show();
});

// Handler untuk submit form triase
$("#triase_igd").on("submit", "#form_triase_igd", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  
  // Validasi form
  var required_fields = ['tgl_triase', 'petugas_id', 'kesadaran_triase', 'airway', 'breathing', 'circulation', 'kategori'];
  var is_valid = true;
  var error_message = '';
  
  required_fields.forEach(function(field) {
    var field_value = $('input[name="' + field + '"], select[name="' + field + '"]').val();
    if(!field_value || field_value.trim() === '') {
      is_valid = false;
      error_message += 'Field ' + field + ' harus diisi\n';
      $('input[name="' + field + '"], select[name="' + field + '"]').addClass('has-error');
    } else {
      $('input[name="' + field + '"], select[name="' + field + '"]').removeClass('has-error');
    }
  });
  
  if(!is_valid) {
    alert('Validasi Error:\n' + error_message);
    return false;
  }
  
  // Serialize form data
  var formData = $(this).serialize();
  
  var url = baseURL + '/dokter_igd/triaseigdsave?t=' + mlite.token;
  $.post(url, formData, function(response) {
    try {
      var data = JSON.parse(response);
      var audio = new Audio('{?=url()?}/assets/sound/' + data.status + '.mp3');
      audio.play();
      if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
        let payload = {
            'action' : 'simpan',
            'modul' : 'dokter_igd'
        }
        ws.send(JSON.stringify(payload));
      }
      if(data.status === 'success') {
        alert(data.msg);
        // Refresh form dengan data terbaru
        var no_rawat = $('input[name="no_rawat"]').val();
        var no_rkm_medis = $('input[name="no_rkm_medis"]').val();
        var nm_pasien = $('input[name="nm_pasien"]').val();
        var tgl_registrasi = $('input[name="tgl_registrasi"]').val();
        
        // Reload triase form
        var reload_url = baseURL + '/dokter_igd/triaseigd?t=' + mlite.token;
        $.post(reload_url, {
          no_rawat: no_rawat,
          no_rkm_medis: no_rkm_medis,
          nm_pasien: nm_pasien,
          tgl_registrasi: tgl_registrasi
        }, function(reload_data) {
          $("#triase_igd").html(reload_data);
        });
      } else {
        alert('Error: ' + data.msg);
      }
    } catch(e) {
      alert('Error: Gagal memproses response dari server');
      console.log('Response error:', e);
      console.log('Raw response:', response);
    }
  }).fail(function(xhr, status, error) {
    alert('Error: Gagal mengirim data ke server\nStatus: ' + status + '\nError: ' + error);
    console.log('AJAX Error:', xhr.responseText);
  });
});

// Handler untuk tombol hapus triase (jika diperlukan)
$("#triase_igd").on("click", "#btn_hapus_triase", function(event){
  var baseURL = mlite.url + '/' + mlite.admin;
  event.preventDefault();
  
  if(confirm('Apakah Anda yakin ingin menghapus data triase ini?')) {
    var no_rawat = $('input[name="no_rawat"]').val();
    
    var url = baseURL + '/dokter_igd/triaseigddelete?t=' + mlite.token;
    $.post(url, {no_rawat: no_rawat}, function(response) {
      try {
        var data = JSON.parse(response);
        var audio = new Audio('{?=url()?}/assets/sound/' + data.status + '.mp3');
        audio.play();
        if(typeof ws != 'undefined' && typeof ws.readyState != 'undefined' && ws.readyState == 1){
          let payload = {
              'action' : 'simpan',
              'modul' : 'dokter_igd'
          }
          ws.send(JSON.stringify(payload));
        }
        if(data.status === 'success') {
          alert(data.msg);
          $("#triase_igd").hide();
          $("#display").show();
        } else {
          alert('Error: ' + data.msg);
        }
      } catch(e) {
        alert('Error: Gagal memproses response dari server');
        console.log('Response error:', e);
      }
    }).fail(function(xhr, status, error) {
      alert('Error: Gagal mengirim data ke server');
      console.log('AJAX Error:', xhr.responseText);
    });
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
          $("#dokter_igd #display").show().load(baseURL + '/dokter_igd/display?t=' + mlite.token);
        }
      }
    }catch(e){
      // console.log(e);
    }
  }
  
  
  koneksiWebsocket();

{/if}

// Buka SOAP pasien otomatis bila halaman dibuka dengan ?no_rawat=... (mis. tautan dari modul lain).
{if: $this->core->checkPermission($this->core->getUserInfo('username'), 'can_update', 'dokter_igd') == true}
$(function () {
  var $manage = $('#manage');
  var noRawat = $manage.data('auto-no-rawat');

  if (!noRawat) {
    return;
  }

  $('input:text[name=no_rawat]').val(noRawat);
  $('input:text[name=no_rkm_medis]').val($manage.data('auto-no-rkm-medis'));
  $('input:text[name=nm_pasien]').val($manage.data('auto-nm-pasien'));
  $('input:text[name=umur]').val($manage.data('auto-umur'));
  $('input:text[name=tgl_registrasi]').val($manage.data('auto-tgl-registrasi'));
  $('#display').hide();

  var baseURL = mlite.url + '/' + mlite.admin;

  $.post(baseURL + '/dokter_igd/soap?t=' + mlite.token, {no_rawat: noRawat}, function (data) {
    $('#form_rincian').hide();
    $('#form').hide();
    $('#notif').hide();
    $('#form_soap').show();
    $('#soap').html(data).show();
  });
});
{/if}
