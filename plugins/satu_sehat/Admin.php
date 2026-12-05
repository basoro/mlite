<?php

namespace Plugins\Satu_Sehat;

use SatuSehat\Src\CarePlan;
use Systems\AdminModule;
use SatuSehat\Src\ClinicalImpression;
use SatuSehat\Src\Composition;
use SatuSehat\Src\Condition;
use SatuSehat\Src\DiagnosticReport;
use SatuSehat\Src\Respiratory;
use SatuSehat\Src\Observation;
use SatuSehat\Src\Medication;
use SatuSehat\Src\MedicationDispense;
use SatuSehat\Src\MedicationRequest;
use SatuSehat\Src\Procedure;
use SatuSehat\Src\QuestionareMedication;
use SatuSehat\Src\ServiceRequest;
use SatuSehat\Src\Temperature;
use SatuSehat\Src\Specimen;

class Admin extends AdminModule
{

  private $authurl;
  private $fhirurl;
  private $clientid;
  private $secretkey;
  private $organizationid;

  /**
   * Instance tanpa argumen dipakai ErmFromSatuSehatHelper (plugin klaim_bpjs_satusehat)
   * via reflection; fallback ke $GLOBALS['core'] agar tetap punya akses DB & settings.
   */
  public function __construct($core = null)
  {
    if ($core === null && isset($GLOBALS['core']) && $GLOBALS['core'] instanceof \Systems\Main) {
      $core = $GLOBALS['core'];
    }
    if ($core === null) {
      throw new \RuntimeException('Plugins\\Satu_Sehat\\Admin membutuhkan instance Systems\\Main.');
    }
    parent::__construct($core);
  }

  public function init()
  {
    $this->authurl = $this->settings->get('satu_sehat.authurl');
    $this->fhirurl = $this->settings->get('satu_sehat.fhirurl');
    $this->clientid = $this->settings->get('satu_sehat.clientid');
    $this->secretkey = $this->settings->get('satu_sehat.secretkey');
    $this->organizationid = $this->settings->get('satu_sehat.organizationid');
  }

  public function getObatByCode($code)
  {
    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products?identifier=kfa&code=' . urlencode($code),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function navigation()
  {
    return [
      'Kelola' => 'manage',
      'Referensi Praktisi' => 'praktisi',
      'Referensi Pasien' => 'pasien',
      'Mapping Departemen' => 'departemen',
      'Mapping Lokasi' => 'lokasi',
      'Mapping Praktisi' => 'mappingpraktisi',
      'Mapping Obat' => 'mappingobat',
      'Mapping Laboratorium' => 'mappinglab',
      'Mapping Radiologi' => 'mappingrad',
      'Mapping Tindakan' => 'mappingtindakan',
      'ERM Rawat Jalan' => 'ermralan',
      'ERM Bundle' => 'ermralanbundle',
      'Log ERM' => 'ermralanlog',
      'Mapping Resource ERM' => 'ermralanmapping',
      'ERM Rawat Inap' => 'ermranap',
      'ERM Bundle Ranap' => 'ermranapbundle',
      'Log ERM Ranap' => 'ermranaplog',
      'Mapping Resource Ranap' => 'ermranapmapping',
      'ERM IGD' => 'ermigd',
      'ERM Bundle IGD' => 'ermigdbundle',
      'Log ERM IGD' => 'ermigdlog',
      'Mapping Resource IGD' => 'ermigdmapping',
      'Data Response' => 'response',
      'Verifikasi KYC' => 'kyc',
      'Pengaturan' => 'settings',
    ];
  }

  public function getManage()
  {
    $sub_modules = [
      ['name' => 'ERM Rawat Jalan', 'url' => url([ADMIN, 'satu_sehat', 'ermralan']), 'icon' => 'heart', 'desc' => 'Rekam medis elektronik rawat jalan & sinkronisasi SATUSEHAT'],
      ['name' => 'ERM Rawat Inap', 'url' => url([ADMIN, 'satu_sehat', 'ermranap']), 'icon' => 'heart', 'desc' => 'Rekam medis elektronik rawat inap & sinkronisasi SATUSEHAT'],
      ['name' => 'ERM IGD', 'url' => url([ADMIN, 'satu_sehat', 'ermigd']), 'icon' => 'heart', 'desc' => 'Rekam medis elektronik IGD (triase & gawat darurat) & sinkronisasi SATUSEHAT'],
      ['name' => 'Referensi Praktisi', 'url' => url([ADMIN, 'satu_sehat', 'praktisi']), 'icon' => 'heart', 'desc' => 'Referensi praktisi satu sehat'],
      ['name' => 'Referensi Pasien', 'url' => url([ADMIN, 'satu_sehat', 'pasien']), 'icon' => 'heart', 'desc' => 'Referensi pasien satu sehat'],
      ['name' => 'Mapping Departemen', 'url' => url([ADMIN, 'satu_sehat', 'departemen']), 'icon' => 'heart', 'desc' => 'Mapping departemen satu sehat'],
      ['name' => 'Mapping Lokasi', 'url' => url([ADMIN, 'satu_sehat', 'lokasi']), 'icon' => 'heart', 'desc' => 'Mapping lokasi satu sehat'],
      ['name' => 'Mapping Praktisi', 'url' => url([ADMIN, 'satu_sehat', 'mappingpraktisi']), 'icon' => 'heart', 'desc' => 'Mapping praktisi satu sehat'],
      ['name' => 'Mapping Obat', 'url' => url([ADMIN, 'satu_sehat', 'mappingobat']), 'icon' => 'heart', 'desc' => 'Mapping obat satu sehat'],
      ['name' => 'Mapping Laboratorium', 'url' => url([ADMIN, 'satu_sehat', 'mappinglab']), 'icon' => 'heart', 'desc' => 'Mapping laboratorium satu sehat'],
      ['name' => 'Mapping Radiologi', 'url' => url([ADMIN, 'satu_sehat', 'mappingrad']), 'icon' => 'heart', 'desc' => 'Mapping radiologi satu sehat'],
      ['name' => 'Mapping Tindakan', 'url' => url([ADMIN, 'satu_sehat', 'mappingtindakan']), 'icon' => 'heart', 'desc' => 'Mapping tindakan (jns_perawatan) ke kode KPTL'],
      ['name' => 'Data Response', 'url' => url([ADMIN, 'satu_sehat', 'response']), 'icon' => 'heart', 'desc' => 'Data encounter satu sehat'],
      ['name' => 'Verifikasi KYC', 'url' => url([ADMIN, 'satu_sehat', 'kyc']), 'icon' => 'heart', 'desc' => 'Verifikasi KYC satu sehat'],
      ['name' => 'Pengaturan', 'url' => url([ADMIN, 'satu_sehat', 'settings']), 'icon' => 'heart', 'desc' => 'Pengaturan satu sehat'],
    ];
    return $this->draw('manage.html', ['sub_modules' => $sub_modules]);
  }

  public function getToken()
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->settings->get('satu_sehat.authurl') . '/accesstoken?grant_type=client_credentials',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => 'client_id=' . $this->clientid . '&client_secret=' . $this->secretkey,
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;    
    // exit();
  }

  private function getAccessToken(): string
  {
    $raw = $this->getToken();
    $obj = json_decode($raw);
    if (is_object($obj) && isset($obj->access_token) && is_string($obj->access_token)) {
      return $obj->access_token;
    }
    return '';
  }

  public function getPractitioner($nik_dokter)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Practitioner?identifier=https://fhir.kemkes.go.id/id/nik|' . $nik_dokter,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;
    // exit();

  }

  public function getDicomRouter()
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => 'https://api-satusehat.kemkes.go.id/dicom-router',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo '<pre>' . $response . '</pre>';
    exit();

  }

  public function getPractitionerID($nik_dokter)
  {
    echo json_decode($this->getPractitioner($nik_dokter))->entry[0]->resource->id;
    exit();
  }

  public function getPractitionerByID($id_dokter)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Practitioner/' . $id_dokter,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'GET',
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getPatient($nik_pasien)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Patient?identifier=https://fhir.kemkes.go.id/id/nik|' . $nik_pasien,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET'
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;
    // exit();

  }

  public function getPatientID($nik_pasien)
  {
    echo json_decode($this->getPatient($nik_pasien))->entry[0]->resource->id;
    exit();
  }

  public function getPatientByID($id_pasien)
  {

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Patient/' . $id_pasien,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'GET',
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganization($kode_departemen, $kode_organization = '')
  {
    $partOf = $this->organizationid;
    $nameResource = $this->core->getDepartemenInfo($kode_departemen);
    if ($kode_organization != '') {
      $partOf = $kode_organization;
      $nameResource = $this->core->getPoliklinikInfo('nm_poli', $kode_departemen);
    }
    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Organization",
        "active": true,
        "identifier": [
            {
                "use": "official",
                "system": "http://sys-ids.kemkes.go.id/organization/' . $this->organizationid . '",
                "value": "' . $kode_departemen . '"
            }
        ],
        "type": [
            {
                "coding": [
                    {
                        "system": "http://terminology.hl7.org/CodeSystem/organization-type",
                        "code": "dept",
                        "display": "Hospital Department"
                    }
                ]
            }
        ],
        "name": "' . $nameResource . '",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '",
                "use": "work"
            },
            {
                "system": "url",
                "value": "www.' . $this->settings->get('settings.email') . '",
                "use": "work"
            }
        ],
        "address": [
            {
                "use": "work",
                "type": "both",
                "line": [
                    "' . $this->settings->get('settings.alamat') . '"
                ],
                "city": "' . $this->settings->get('settings.kota') . '",
                "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
                "country": "ID",
                "extension": [
                    {
                        "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                        "extension": [
                            {
                                "url": "province",
                                "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                            },
                            {
                                "url": "city",
                                "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                            },
                            {
                                "url": "district",
                                "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                            },
                            {
                                "url": "village",
                                "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                            }
                        ]
                    }
                ]
            }
        ],
        "partOf": {
            "reference": "Organization/' . $partOf . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    return $response;
    // echo $response;
    // exit();    
  }

  public function getOrganizationById($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization/' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganizationByPart($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization?partof=' . $this->organizationid,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getOrganizationUpdate($kode_departemen)
  {

    $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Organization/' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'PUT',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Organization",
        "id":"' . $mlite_satu_sehat_departemen['id_organisasi_satusehat'] . '",
        "active": true,
        "identifier": [
            {
                "use": "official",
                "system": "http://sys-ids.kemkes.go.id/organization/' . $this->organizationid . '",
                "value": "' . $kode_departemen . '"
            }
        ],
        "type": [
            {
                "coding": [
                    {
                        "system": "http://terminology.hl7.org/CodeSystem/organization-type",
                        "code": "dept",
                        "display": "Hospital Department"
                    }
                ]
            }
        ],
        "name": "' . $this->core->getDepartemenInfo($kode_departemen) . '",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '",
                "use": "work"
            },
            {
                "system": "url",
                "value": "www.' . $this->settings->get('settings.email') . '",
                "use": "work"
            }
        ],
        "address": [
            {
                "use": "work",
                "type": "both",
                "line": [
                    "' . $this->settings->get('settings.alamat') . '"
                ],
                "city": "' . $this->settings->get('settings.kota') . '",
                "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
                "country": "ID",
                "extension": [
                    {
                        "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                        "extension": [
                            {
                                "url": "province",
                                "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                            },
                            {
                                "url": "city",
                                "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                            },
                            {
                                "url": "district",
                                "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                            },
                            {
                                "url": "village",
                                "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                            }
                        ]
                    }
                ]
            }
        ],
        "partOf": {
            "reference": "Organization/' . $this->settings->get('satu_sehat.organizationid') . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getLocation($kode, $kode_organization = '')
  {
    $lokasi = '';
    if (!empty($this->core->getPoliklinikInfo('nm_poli', $kode))) {
      $lokasi = $this->core->getPoliklinikInfo('nm_poli', $kode);
    } else {
      $lokasi = $this->core->getBangsalInfo('nm_bangsal', $kode);
    }

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Location",
        "identifier": [
            {
                "system": "http://sys-ids.kemkes.go.id/location/' . $this->organizationid . '",
                "value": "' . $kode . '"
            }
        ],
        "status": "active",
        "name": "' . $lokasi . '",
        "description": "' . $kode . ' - ' . $lokasi . '",
        "mode": "instance",
        "telecom": [
          {
              "system": "phone",
              "value": "' . $this->settings->get('settings.nomor_telepon') . '",
              "use": "work"
          },
          {
              "system": "email",
              "value": "' . $this->settings->get('settings.email') . '",
              "use": "work"
          },
          {
              "system": "url",
              "value": "www.' . $this->settings->get('settings.email') . '",
              "use": "work"
          }
        ],
        "address": {
            "use": "work",
            "line": [
                "' . $this->settings->get('settings.alamat') . '"
            ],
            "city": "' . $this->settings->get('settings.kota') . '",
            "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
            "country": "ID",
            "extension": [
                {
                    "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                    "extension": [
                        {
                            "url": "province",
                            "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                        },
                        {
                            "url": "city",
                            "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                        },
                        {
                            "url": "district",
                            "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                        },
                        {
                            "url": "village",
                            "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                        },
                        {
                            "url": "rt",
                            "valueCode": "1"
                        },
                        {
                            "url": "rw",
                            "valueCode": "2"
                        }
                    ]
                }
            ]
        },
        "physicalType": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/location-physical-type",
                    "code": "ro",
                    "display": "Room"
                }
            ]
        },
        "position": {
            "longitude": ' . $this->settings->get('satu_sehat.longitude') . ',
            "latitude": ' . $this->settings->get('satu_sehat.latitude') . ',
            "altitude": 0
      },
        "managingOrganization": {
            "reference": "Organization/' . $kode_organization . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    if (json_decode($response)->issue[0]->code == 'duplicate') {
      $curl = curl_init();
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->settings->get('satu_sehat.fhirurl') . '/Location?organization=' . $kode_organization,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'GET',
      ));

      $response = curl_exec($curl);
    }

    curl_close($curl);

    return $response;
    // echo $response;
  }

  public function getLocationByOrgId($kode_departemen)
  {

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location?organization=' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getLocationUpdate($kode_departemen)
  {

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kode_departemen)->oneArray();

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Location/' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'PUT',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Location",
        "id": "' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] . '",
        "identifier": [
            {
                "system": "http://sys-ids.kemkes.go.id/location/' . $this->organizationid . '",
                "value": "' . $mlite_satu_sehat_lokasi['kode'] . '"
            }
        ],
        "status": "inactive",
        "name": "' . $mlite_satu_sehat_lokasi['lokasi'] . '",
        "description": "' . $mlite_satu_sehat_lokasi['kode'] . ' - ' . $mlite_satu_sehat_lokasi['lokasi'] . '",
        "mode": "instance",
        "telecom": [
            {
                "system": "phone",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "fax",
                "value": "' . $this->settings->get('settings.nomor_telepon') . '",
                "use": "work"
            },
            {
                "system": "email",
                "value": "' . $this->settings->get('settings.email') . '"
            },
            {
                "system": "url",
                "value": "' . $this->settings->get('settings.website') . '",
                "use": "work"
            }
        ],
        "address": {
            "use": "work",
            "line": [
                "' . $this->settings->get('settings.alamat') . '"
            ],
            "city": "' . $this->settings->get('settings.kota') . '",
            "postalCode": "' . $this->settings->get('satu_sehat.kodepos') . '",
            "country": "ID",
            "extension": [
                {
                    "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode",
                    "extension": [
                        {
                            "url": "province",
                            "valueCode": "' . $this->settings->get('satu_sehat.propinsi') . '"
                        },
                        {
                            "url": "city",
                            "valueCode": "' . $this->settings->get('satu_sehat.kabupaten') . '"
                        },
                        {
                            "url": "district",
                            "valueCode": "' . $this->settings->get('satu_sehat.kecamatan') . '"
                        },
                        {
                            "url": "village",
                            "valueCode": "' . $this->settings->get('satu_sehat.kelurahan') . '"
                        },
                        {
                            "url": "rt",
                            "valueCode": "1"
                        },
                        {
                            "url": "rw",
                            "valueCode": "2"
                        }
                    ]
                }
            ]
        },
        "physicalType": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/location-physical-type",
                    "code": "ro",
                    "display": "Room"
                }
            ]
        },
        "position": {
            "longitude": -6.23115426275766,
            "latitude": 106.83239885393944,
            "altitude": 0
        },
        "managingOrganization": {
            "reference": "Organization/' . $this->settings->get('satu_sehat.organizationid') . '"
        }
    }',
    ));

    $response = curl_exec($curl);

    curl_close($curl);
    echo $response;
    exit();
  }

  public function getEncounter($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $endTime = date("H:i:s", strtotime('+10 minutes', strtotime($jam_reg)));

    $code = 'AMB';
    $display = 'ambulatory';
    if ($status_lanjut == 'Ranap') {
      $kd_poli = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $kd_bangsal = $this->core->getKamarInfo('kd_bangsal', $kd_poli);
      $nm_poli = $this->core->getBangsalInfo('nm_bangsal', $kd_bangsal);
      $code = 'IMP';
      $display = 'inpatient encounter';
    }

    if ($kd_poli == $this->settings->get('settings.igd') && $status_lanjut == 'Ralan') {
      $code = 'EMER';
      $display = 'emergency encounter';
    }

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
    if ($status_lanjut == 'Ranap') {
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_bangsal)->oneArray();
    }
    $praktisi_id = isset($no_ktp_dokter['practitioner_id']) ? $no_ktp_dokter['practitioner_id'] : '';
    $lokasi_id = isset($mlite_satu_sehat_lokasi['id_lokasi_satusehat']) ? $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] : '';

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $curl = curl_init();
    $json = '{
      "resourceType": "Encounter",
      "status": "arrived",
      "class": {
          "system": "http://terminology.hl7.org/CodeSystem/v3-ActCode",
          "code": "' . $code . '",
          "display": "' . $display . '"
      },
      "subject": {
          "reference": "Patient/' . $ihs_patient . '",
          "display": "' . $nama_pasien . '"
      },
      "participant": [
          {
              "type": [
                  {
                      "coding": [
                          {
                              "system": "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                              "code": "ATND",
                              "display": "attender"
                          }
                      ]
                  }
              ],
              "individual": {
                  "reference": "Practitioner/' . $praktisi_id . '",
                  "display": "' . $nama_dokter . '"
              }
          }
      ],
      "period": {
          "start": "' . $tgl_registrasi . 'T' . $jam_reg . '' . $zonawaktu . '"
      },
      "location": [
          {
              "location": {
                  "reference": "Location/' . $lokasi_id . '",
                  "display": "' . $kd_poli . ' ' . $nm_poli . '"
              }
          }
      ],
      "statusHistory": [
          {
              "status": "arrived",
              "period": {
                  "start": "' . $tgl_registrasi . 'T' . $jam_reg . '' . $zonawaktu . '",
                  "end": "' . $tgl_registrasi . 'T' . $endTime . '' . $zonawaktu . '"
              }
          }
      ],
      "serviceProvider": {
          "reference": "Organization/' . $this->organizationid . '"
      },
      "identifier": [
          {
              "system": "http://sys-ids.kemkes.go.id/encounter/' . $this->organizationid . '",
              "value": "' . $no_rawat . '"
          }
      ]
    }';
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Encounter',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $json,
    ));

    $response = curl_exec($curl);

    $decoded = json_decode($response);
    $id_encounter = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim encounter platform Satu Sehat!!';
    if ($id_encounter) {
      $this->db('mlite_satu_sehat_response')->save([
        'no_rawat' => $no_rawat,
        'id_encounter' => $id_encounter
      ]);
      $pesan = 'Sukses mengirim encounter platform Satu Sehat!!';
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('encounter.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response), 'json' => $json]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  public function getEncounterById($encounter_id, $type)
  {
    if ($type == '') {
      $type = 'ClinicalImpression';
    }
    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/' . $type . '?encounter=' . $encounter_id,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'GET',
    ));

    $response = curl_exec($curl);

    curl_close($curl);

    $result = json_decode($response, true);

    echo $result['entry'][0]['resource']['id'] ?? null;
    exit();
  }

  public function getEncounterBundle($no_rawat, $param = '')
  {

    $zonawaktu = '+00:00';

    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $inProg = $this->db('pemeriksaan_ralan')->select(['tgl' => 'tgl_perawatan', 'jam' => 'jam_rawat', 'respirasi' => 'respirasi', 'suhu' => 'suhu_tubuh', 'tensi' => 'tensi', 'nadi' => 'nadi', 'penilaian' => 'penilaian', 'keluhan' => 'keluhan'])->where('no_rawat', $no_rawat)->oneArray();
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->where('prioritas', '1')
      ->oneArray();
    $_prosedure_pasien = $this->db('prosedur_pasien')->select(['deskripsi_pendek' => 'icd9.deskripsi_pendek', 'kode' => 'icd9.kode'])->join('icd9', 'icd9.kode = prosedur_pasien.kode')->where('prosedur_pasien.no_rawat', $no_rawat)->where('prosedur_pasien.status', 'Ralan')->where('prosedur_pasien.prioritas', '1')->oneArray();
    $prosedure_pasien = $_prosedure_pasien['deskripsi_pendek'] ?? '';
    $kode_prosedure_pasien = $_prosedure_pasien['kode'] ?? '';
    // Harden: avoid deprecated calls with null and only mutate when safe
    if ($kode_prosedure_pasien !== '' && strpos($kode_prosedure_pasien, '.') === false && strlen($kode_prosedure_pasien) >= 2) {
      $kode_prosedure_pasien = substr_replace($kode_prosedure_pasien, '.', 2, 0);
    }

    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $code = 'AMB';
    $display = 'ambulatory';
    if ($status_lanjut == 'Ranap') {
      $kd_poli = $this->core->getKamarInapInfo('kd_kamar', $no_rawat);
      $kd_bangsal = $this->core->getKamarInfo('kd_bangsal', $kd_poli);
      $nm_poli = $this->core->getBangsalInfo('nm_bangsal', $kd_bangsal);
      $code = 'IMP';
      $display = 'inpatient encounter';
    }

    $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();

    $respiratory = '';
    $suhu = '';
    $diastole = '';
    $sistole = '';
    $nadi = '';
    $procedure = '';
    $uuid_encounter = $this->gen_uuid();
    $uuid_condition = $this->gen_uuid();
    $uuid_respiration = $this->gen_uuid();
    $uuid_suhu = $this->gen_uuid();
    $uuid_sistolik = $this->gen_uuid();
    $uuid_diastolik = $this->gen_uuid();
    $uuid_nadi = $this->gen_uuid();
    $uuid_procedure = $this->gen_uuid();
    $uuid_composition = $this->gen_uuid();
    $uuid_clinical_impression_history = $this->gen_uuid();
    $uuid_clinical_impression_prognosis = $this->gen_uuid();
    // $cek_ihs = $this->core->getPasienInfo('nip',$no_rkm_medis);
    // $ihs_patient = $cek_ihs;
    // if ($ihs_patient == '' || $ihs_patient == '-') {
    $ihs_patient = '';
    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }
    // $this->db('pasien')->where('no_rkm_medis',$no_rkm_medis)->update('nip',$ihs_patient);
    // }

    $sistole = strtok($inProg['tensi'], '/');
    $diastole = substr($inProg['tensi'], strpos($inProg['tensi'], '/') + 1);

    if ($inProg['tensi'] != '') {
      $diastole = '{
        "fullUrl": "urn:uuid:' . $uuid_diastolik . '",
        "resource": {
            "resourceType": "Observation",
            "status": "final",
            "category": [
                {
                    "coding": [
                        {
                            "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code": "vital-signs",
                            "display": "Vital Signs"
                        }
                    ]
                }
            ],
            "code": {
                "coding": [
                    {
                      "system": "http://loinc.org",
                      "code": "8462-4",
                      "display": "Diastolic blood pressure"
                    }
                ]
            },
            "subject": {
                "reference": "Patient/' . $ihs_patient . '"
            },
            "performer": [
                {
                    "reference": "Practitioner/' . $no_ktp_dokter['practitioner_id'] . '"
                }
            ],
            "encounter": {
                "reference": "urn:uuid:' . $uuid_encounter . '",
                "display": "Pemeriksaan Fisik Diastolik ' . $nama_pasien . ' di ' . $tgl_registrasi . '"
            },
            "effectiveDateTime": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '",
            "issued": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '",
            "bodySite": {
              "coding": [
                  {
                      "system": "http://snomed.info/sct",
                      "code": "368209003",
                      "display": "Right arm"
                  }
              ]
            },
            "valueQuantity": {
                "value": ' . $diastole . ',
                "unit": "mm[Hg]",
                "system": "http://unitsofmeasure.org",
                "code": "mm[Hg]"
            },
            "interpretation": [
              {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation",
                          "code": "L",
                          "display": "low"
                      }
                  ],
                  "text": "Di bawah nilai referensi"
              }
            ]
        },
        "request": {
            "method": "POST",
            "url": "Observation"
        }
      },';
      $sistole = '{
        "fullUrl": "urn:uuid:' . $sistole . '",
        "resource": {
            "resourceType": "Observation",
            "status": "final",
            "category": [
                {
                    "coding": [
                        {
                            "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                            "code": "vital-signs",
                            "display": "Vital Signs"
                        }
                    ]
                }
            ],
            "code": {
                "coding": [
                    {
                      "system": "http://loinc.org",
                      "code": "8462-4",
                      "display": "Diastolic blood pressure"
                    }
                ]
            },
            "subject": {
                "reference": "Patient/' . $ihs_patient . '"
            },
            "performer": [
                {
                    "reference": "Practitioner/' . $no_ktp_dokter['practitioner_id'] . '"
                }
            ],
            "encounter": {
                "reference": "urn:uuid:' . $uuid_encounter . '",
                "display": "Pemeriksaan Fisik Sistole ' . $nama_pasien . ' di ' . $tgl_registrasi . '"
            },
            "effectiveDateTime": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '",
            "issued": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '",
            "valueQuantity": {
                "value": ' . $inProg['respirasi'] . ',
                "unit": "breaths/minute",
                "system": "http://unitsofmeasure.org",
                "code": "/min"
            }
        },
        "request": {
            "method": "POST",
            "url": "Observation"
        }
      },';
    }

    $composition_json = '';
    $display_composition = "Kunjungan ' . $nama_pasien . ' di tanggal ' . $tgl_registrasi . '";
    $zonaWaktu_composition = $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu;
    $composition = new Composition(
      $uuid_encounter,
      $uuid_composition,
      $ihs_patient,
      $no_ktp_dokter['practitioner_id'],
      $nama_pasien,
      $nama_dokter,
      $no_rawat,
      $this->organizationid,
      $display_composition,
      $zonaWaktu_composition
    );
    $composition_json = $composition->toJson();

    $respiratory_json = '';
    if (!in_array($inProg['respirasi'], ['', '-'])) {
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $display_respiratory = "Pemeriksaan Fisik Pernafasan ' . $nama_pasien . ' di ' . $tgl_registrasi . '";
      $respiratory = new Respiratory(
        $uuid_encounter,
        $uuid_respiration,
        $ihs_patient,
        $no_ktp_dokter['practitioner_id'],
        $inProg['respirasi'],
        $zonaWaktu,
        $display_respiratory
      );
      $respiratory_json = $respiratory->toJson();
    }

    $temperatur_json = '';
    if ($inProg['suhu'] != '') {
      $value_temp = 'N';
      $display_temp = 'Normal';
      $text_temp = 'antara';
      if ($inProg['suhu'] > 37) {
        $value_temp = 'H';
        $display_temp = 'High';
        $text_temp = 'atas';
      }
      if ($inProg['suhu'] < 36) {
        $value_temp = 'L';
        $display_temp = 'Low';
        $text_temp = 'bawah';
      }
      $display_encounter_temp = "Pemeriksaan Fisik Suhu ' . $nama_pasien . ' di ' . $tgl_registrasi . '";
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $suhu = new Temperature(
        $uuid_encounter,
        $uuid_suhu,
        $ihs_patient,
        $no_ktp_dokter['practitioner_id'],
        str_replace(',', '.', $inProg['suhu']),
        $display_encounter_temp,
        $value_temp,
        $display_temp,
        $text_temp,
        $zonaWaktu
      );
      $temperatur_json = $suhu->toJson();
    }

    $heart_rate_json = '';
    if (!in_array($inProg['nadi'], ['', '-'])) {
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $display_nadi = "Pemeriksaan Fisik Nadi ' . $nama_pasien . ' di ' . $tgl_registrasi . '";
      $nadi = new Observation($uuid_encounter, $uuid_nadi, $ihs_patient, $no_ktp_dokter['practitioner_id'], $inProg['nadi'], $zonaWaktu, $display_nadi, 'nadi');
      $heart_rate_json = $nadi->toJsonBundle() . ',';
    }

    $condition_json = '';
    if ($diagnosa_pasien['kd_penyakit'] != '') {
      $display_condition = $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi;
      $condition = new Condition(
        $uuid_encounter,
        $uuid_condition,
        $diagnosa_pasien['kd_penyakit'],
        $diagnosa_pasien['nm_penyakit'],
        $ihs_patient,
        $nama_pasien,
        $display_condition
      );
      $condition_json = $condition->toJson();
    }

    $procedure_json = '';
    if ($prosedure_pasien) {
      $display_procedure = "Tindakan pada ' . $nama_pasien . ' di tanggal ' . $tgl_registrasi . '";
      $zonaWaktu = $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu;
      $procedure = new Procedure(
        $uuid_encounter,
        $uuid_procedure,
        $kode_prosedure_pasien,
        $prosedure_pasien,
        $ihs_patient,
        $nama_pasien,
        $display_procedure,
        $zonaWaktu,
        $no_ktp_dokter['practitioner_id'],
        $nama_dokter,
        $diagnosa_pasien['kd_penyakit'],
        $diagnosa_pasien['nm_penyakit']
      );
      $procedure_json = $procedure->toJson();
    }

    $careplan_json = '';
    $cek_ranap = $this->db('kamar_inap')->where('no_rawat', $no_rawat)->oneArray();
    if ($cek_ranap) {
      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Dirawat Inapkan", "Rawat Inap", $no_ktp_dokter['practitioner_id']);
      $careplan_json = $careplan->toJsonBundle() . ',';
    }

    $medicationforrequest_json = '';
    $medicationrequest_json = '';
    // map of MedicationRequest UUIDs by drug code for later linking
    $medicationrequest_ids = [];
    $no = 1;
    $cek_resep = $this->db('resep_dokter')->join('resep_obat', 'resep_obat.no_resep = resep_dokter.no_resep')->where('no_rawat', $no_rawat)->where('status', 'ralan')->toArray();
    foreach ($cek_resep as $value) {
      $cek_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $value['kode_brng'])->oneArray();
      if ($cek_obat) {
        $uuid_medication = $this->gen_uuid();
        $uuid_medicationrequest = $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if ($cek_obat['satuan_den'] == '385057009' || $cek_obat['satuan_den'] == '421366001') {
          $system_cek = 'http://snomed.info/sct';
        }

        $medication = new Medication(
          $uuid_medication,
          $this->organizationid,
          $no_rawat,
          $cek_obat['kode_kfa'],
          $cek_obat['nama_kfa'],
          $cek_obat['kode_sediaan'],
          $cek_obat['nama_sediaan'],
          $cek_obat['kode_bahan'],
          $cek_obat['nama_bahan'],
          $cek_obat['satuan_num'],
          $cek_obat['numerator'],
          $cek_obat['satuan_den'],
          $system_cek,
          $value['jml'],
          $no . $this->ran_char()
        );
        $medicationforrequest_json .= $medication->toJson();

        $time_authored = $this->convertTimeSatset($value['tgl_peresepan'] . ' ' . $value['jam_peresepan']) . $zonawaktu;
        $medicationrequest = new MedicationRequest(
          $uuid_medication,
          $uuid_medicationrequest,
          $this->organizationid,
          $value['no_resep'],
          $cek_obat['nama_kfa'],
          $ihs_patient,
          $nama_pasien,
          $time_authored,
          $no_ktp_dokter['practitioner_id'],
          $nama_dokter,
          $uuid_condition,
          $uuid_encounter,
          $diagnosa_pasien['nm_penyakit'],
          $value['aturan_pakai'],
          $cek_obat['kode_route'],
          $cek_obat['nama_route'],
          $value['jml'],
          $cek_obat['satuan_den'],
          $system_cek,
          $cek_obat['satuan_den'],
          $no . $this->ran_char()
        );
        $medicationrequest_json .= $medicationrequest->toJson();
        // store MR id by drug code for linking in dispense section
        if (!empty($value['kode_brng'])) {
          $medicationrequest_ids[$value['kode_brng']] = $uuid_medicationrequest;
        }

        $no++;
      }
    }

    $medicationfordispense_json = '';
    $medicationdispense_json = '';
    $no = 1;
    $cek_detail = $this->db('detail_pemberian_obat')->where('no_rawat', $no_rawat)->toArray();
    $praktisi_apoteker = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id', 'kd_dokter')->where('jenis_praktisi', 'Apoteker')->toArray();
    // Guard against empty practitioner list
    if (!is_array($praktisi_apoteker) || empty($praktisi_apoteker)) {
      // Fallback: attempt to use prescribing doctor as pharmacist context
      $id_praktisi_apoteker = [
        'practitioner_id' => $no_ktp_dokter['practitioner_id'] ?? ($no_ktp_dokter['practitioner_id'] ?? ''),
        'kd_dokter' => $kd_dokter
      ];
    } else {
      $id_praktisi_apoteker = $praktisi_apoteker[array_rand($praktisi_apoteker)];
    }
    $nama_praktisi_apoteker = $this->core->getPegawaiInfo('nama', $id_praktisi_apoteker['kd_dokter'] ?? $kd_dokter);
    foreach ($cek_detail as $value) {
      $cek_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $value['kode_brng'])->oneArray();
      $cek_aturan_pakai = $this->db('aturan_pakai')->where('no_rawat', $no_rawat)->where('kode_brng', $value['kode_brng'])->where('jam', $value['jam'])->oneArray();
      if ($cek_obat && $cek_aturan_pakai) {
        $uuid_medication_for_dispense = $this->gen_uuid();
        $uuid_medication_dispense = $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if ($cek_obat['satuan_den'] == '385057009' || $cek_obat['satuan_den'] == '421366001') {
          $system_cek = 'http://snomed.info/sct';
        }

        $medication_for_dispense = new Medication(
          $uuid_medication_for_dispense,
          $this->organizationid,
          $no_rawat,
          $cek_obat['kode_kfa'],
          $cek_obat['nama_kfa'],
          $cek_obat['kode_sediaan'],
          $cek_obat['nama_sediaan'],
          $cek_obat['kode_bahan'],
          $cek_obat['nama_bahan'],
          $cek_obat['satuan_num'],
          $cek_obat['numerator'],
          $cek_obat['satuan_den'],
          $system_cek,
          $value['jml'],
          $no . $this->ran_char()
        );
        $medicationfordispense_json .= $medication_for_dispense->toJson();

        $time_prepared_handed = $this->convertTimeSatset($value['tgl_perawatan'] . ' ' . $value['jam']) . $zonawaktu;
        // find matching MedicationRequest id by drug code; fallback to new UUID
        $mr_uuid_for_dispense = $medicationrequest_ids[$value['kode_brng']] ?? $this->gen_uuid();
        $medication_dispense = new MedicationDispense(
          $uuid_medication_dispense,
          $this->organizationid,
          $no_rawat,
          $uuid_medication_for_dispense,
          $cek_obat['nama_kfa'],
          $ihs_patient,
          $nama_pasien,
          $uuid_encounter,
          $id_praktisi_apoteker['practitioner_id'],
          $nama_praktisi_apoteker,
          $mlite_satu_sehat_lokasi['id_lokasi_satusehat'],
          $mr_uuid_for_dispense,
          $time_prepared_handed,
          $time_prepared_handed,
          $cek_aturan_pakai['aturan'],
          $value['jml'],
          $cek_obat['satuan_den'],
          $system_cek,
          $cek_obat['satuan_den'],
          $no . $this->ran_char()
        );
        $medicationdispense_json .= $medication_dispense->toJson();

        $no++;
      }
    }

    $questionare_json = '';
    $careplan_medication_json = '';
    if ($medicationdispense_json) {
      $uuid_questionare = $this->gen_uuid();
      $questionare = new QuestionareMedication($uuid_questionare, $uuid_encounter, $ihs_patient, $nama_pasien, $id_praktisi_apoteker['practitioner_id'], $nama_praktisi_apoteker);
      $questionare_json = $questionare->toJson();

      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Mendapatkan Resep Obat", "Resep Obat", $no_ktp_dokter['practitioner_id']);
      $careplan_medication_json = $careplan->toJsonBundle() . ',';
    }

    $clinical_impression_json_history = '';
    if ($inProg['keluhan'] != '') {
      $clinicalimpression_history = new ClinicalImpression(
        $this->organizationid,
        $uuid_clinical_impression_history,
        $no_rawat,
        $ihs_patient,
        $nama_pasien,
        $uuid_encounter,
        $inProg['keluhan'],
        "in-progress"
      );
      $clinical_impression_json_history = $clinicalimpression_history->toJsonBundle() . ',';
    }

    $clinical_impression_json_prognosis = '';
    if ($inProg['penilaian'] != '') {
      $clinicalimpression = new ClinicalImpression(
        $this->organizationid,
        $uuid_clinical_impression_prognosis,
        $no_rawat,
        $ihs_patient,
        $nama_pasien,
        $uuid_encounter,
        $inProg['penilaian'],
        "completed"
      );
      $clinical_impression_json_prognosis = $clinicalimpression->toJsonBundle() . ',';
    }

    $service_request_lab_json = [];
    $specimen_json = [];
    $observation_lab_json = [];
    $diagnostic_report_json = [];
    $permintaan_lab = $this->db('permintaan_lab')->join('permintaan_pemeriksaan_lab', 'permintaan_lab.noorder = permintaan_pemeriksaan_lab.noorder')->where('no_rawat', $no_rawat)->toArray();
    foreach ($permintaan_lab as $value) {
      $check_mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $value['kd_jenis_prw'])->oneArray();
      if ($check_mapping_lab && $check_mapping_lab['id_template'] != '' && $check_mapping_lab['jenis_pemeriksaan'] == 'tunggal') {
        $praktisi_lab = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id', 'kd_dokter')->where('jenis_praktisi', 'Laboratorium')->toArray();
        $id_praktisi_lab = $praktisi_lab[array_rand($praktisi_lab)];
        $nama_praktisi_lab = $this->core->getPegawaiInfo('nama', $id_praktisi_lab['kd_dokter']);
        $no_ktp_dokter_perujuk = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $value['dokter_perujuk'])->oneArray();
        $nama_dokter_perujuk = $this->core->getPegawaiInfo('nama', $value['dokter_perujuk']);
        $nama_tindakan = $this->db('jns_perawatan_lab')->select('nm_perawatan')->where('kd_jenis_prw', $value['kd_jenis_prw'])->oneArray();
        $time_sampled = $this->convertTimeSatset($value['tgl_sample'] . ' ' . $value['jam_sample']) . $zonawaktu;
        $time_result = $this->convertTimeSatset($value['tgl_hasil'] . ' ' . $value['jam_hasil']) . $zonawaktu;

        $uuid_service_request_lab = $this->gen_uuid();
        $uuid_specimen_lab = $this->gen_uuid();
        $uuid_observation_lab = $this->gen_uuid();
        $uuid_diagnostic_report = $this->gen_uuid();


        $service_request_lab = new ServiceRequest(
          $uuid_service_request_lab,
          $this->organizationid,
          $no_rawat,
          $ihs_patient,
          $uuid_encounter,
          $no_ktp_dokter_perujuk['practitioner_id'],
          $nama_dokter_perujuk,
          $check_mapping_lab['code_loinc'],
          $check_mapping_lab['display_loinc'],
          $check_mapping_lab['code_kptl'],
          $check_mapping_lab['display_kptl'],
          $nama_tindakan['nm_perawatan']
        );
        $service_request_lab_json[] = $service_request_lab->toJsonBundle() . ',';

        $specimen_lab = new Specimen($uuid_specimen_lab, $this->organizationid, $ihs_patient, $nama_pasien, $uuid_service_request_lab, $no_rawat, $time_sampled);
        $specimen_json[] = $specimen_lab->toJsonBundle() . ',';

        $cek_hasil_lab = $this->db('detail_periksa_lab')->where('no_rawat', $no_rawat)->where('kd_jenis_prw', $value['kd_jenis_prw'])->where('tgl_periksa', $value['tgl_hasil'])->where('jam', $value['jam_hasil'])->oneArray();
        $observation_lab = new Observation(
          $uuid_encounter,
          $uuid_observation_lab,
          $ihs_patient,
          $id_praktisi_lab,
          $cek_hasil_lab['nilai'],
          $time_result,
          "",
          "lab",
          $uuid_specimen_lab,
          $uuid_service_request_lab,
          $check_mapping_lab['code_loinc'],
          $check_mapping_lab['display_loinc']
        );
        $observation_lab_json[] = $observation_lab->toJsonBundle() . ',';

        $diagnostic_report_lab = new DiagnosticReport(
          $uuid_diagnostic_report,
          $uuid_specimen_lab,
          $uuid_encounter,
          $uuid_service_request_lab,
          $uuid_observation_lab,
          $id_praktisi_lab,
          $ihs_patient,
          $check_mapping_lab['code_loinc'],
          $check_mapping_lab['display_loinc'],
          $time_result
        );
        $diagnostic_report_json[] = $diagnostic_report_lab->toJsonBundle() . ',';
      }
    }
    $service_request_lab_json_decode = implode("\n", $service_request_lab_json);
    $specimen_lab_json_decode = implode("\n", $specimen_json);
    $observation_lab_json_decode = implode("\n", $observation_lab_json);
    $diagnostic_report_json_decode = implode("\n", $diagnostic_report_json);

    $careplan_service_request_lab_json = '';
    if ($service_request_lab_json_decode) {
      $uuid_careplan = $this->gen_uuid();
      $careplan = new CarePlan($ihs_patient, $uuid_encounter, $uuid_careplan, "Pasien Mendapatkan Pemeriksaan Laboratorium", "Pemeriksaan Laboratorium", $no_ktp_dokter['practitioner_id']);
      $careplan_service_request_lab_json = $careplan->toJsonBundle() . ',';
    }

    // Bundle dari sini ----------------------------------------------------------------------
    $json_bundle = '{
    "resourceType": "Bundle",
    "type": "transaction",
    "entry": [
        {
            "fullUrl": "urn:uuid:' . $uuid_encounter . '",
            "resource": {
                "resourceType": "Encounter",
                "status": "finished",
                "class": {
                    "system": "http://terminology.hl7.org/CodeSystem/v3-ActCode",
                    "code": "' . $code . '",
                    "display": "' . $display . '"
                },
                "subject": {
                    "reference": "Patient/' . $ihs_patient . '",
                    "display": "' . $nama_pasien . '"
                },
                "participant": [
                    {
                        "type": [
                            {
                                "coding": [
                                    {
                                        "system": "http://terminology.hl7.org/CodeSystem/v3-ParticipationType",
                                        "code": "ATND",
                                        "display": "attender"
                                    }
                                ]
                            }
                        ],
                        "individual": {
                            "reference": "Practitioner/' . $no_ktp_dokter['practitioner_id'] . '",
                            "display": "' . $nama_dokter . '"
                        }
                    }
                ],
                "period": {
                    "start": "' . $this->convertTimeSatset($tgl_registrasi . ' ' . $jam_reg) . '' . $zonawaktu . '",
                    "end": "' . $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu . '"
                },
                "location": [
                    {
                        "location": {
                            "reference": "Location/' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] . '",
                            "display": "' . $kd_poli . ' ' . $nm_poli . '"
                        }
                    }
                ],
                "diagnosis": [
                    {
                        "condition": {
                            "reference": "urn:uuid:' . $uuid_condition . '",
                            "display": "' . $diagnosa_pasien['nm_penyakit'] . '"
                        },
                        "use": {
                            "coding": [
                                {
                                    "system": "http://terminology.hl7.org/CodeSystem/diagnosis-role",
                                    "code": "DD",
                                    "display": "Discharge diagnosis"
                                }
                            ]
                        },
                        "rank": 1
                    }
                ],
                "statusHistory": [
                    {
                        "status": "arrived",
                        "period": {
                            "start": "' . $this->convertTimeSatset($tgl_registrasi . ' ' . $jam_reg) . '' . $zonawaktu . '",
                            "end": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '"
                        }
                    },
                    {
                        "status": "in-progress",
                        "period": {
                            "start": "' . $this->convertTimeSatset($inProg['tgl'] . ' ' . $inProg['jam']) . '' . $zonawaktu . '",
                            "end": "' . $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu . '"
                        }
                    },
                    {
                        "status": "finished",
                        "period": {
                            "start": "' . $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu . '",
                            "end": "' . $this->convertTimeSatset($mlite_billing['tgl_billing'] . ' ' . $mlite_billing['jam_billing']) . '' . $zonawaktu . '"
                        }
                    }
                ],
                "serviceProvider": {
                    "reference": "Organization/' . $this->organizationid . '"
                },
                "identifier": [
                    {
                        "system": "http://sys-ids.kemkes.go.id/encounter/' . $this->organizationid . '",
                        "value": "' . $no_rawat . '"
                    }
                ]
            },
            "request": {
                "method": "POST",
                "url": "Encounter"
            }
        },' .
      $respiratory_json .
      $temperatur_json .
      $heart_rate_json .
      $clinical_impression_json_history .
      $careplan_json .
      $careplan_service_request_lab_json .
      $service_request_lab_json_decode .
      $specimen_lab_json_decode .
      $observation_lab_json_decode .
      $diagnostic_report_json_decode .
      $condition_json .
      $procedure_json .
      $careplan_medication_json .
      $medicationforrequest_json .
      $medicationrequest_json .
      $questionare_json .
      $medicationfordispense_json .
      $medicationdispense_json .
      $clinical_impression_json_prognosis .
      $composition_json .
      ']
    }';
    $curl = curl_init();
    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $json_bundle,
    ));

    $response = curl_exec($curl);
    $id_encounter = '';
    $id_condition = '';
    $id_observation_respiratory = NULL;
    $id_observation_temp = NULL;
    $id_observation_nadi = NULL;
    $id_procedure = NULL;
    $id_composition = NULL;
    $id_medication_for_request = NULL;
    $id_medication_request = NULL;
    $id_medication_dispense = NULL;
    $id_clinical_impression = NULL;
    $id_service_request_lab = NULL;
    $id_specimen_lab = NULL;
    $id_observation_lab = NULL;
    $id_diagnostic_report_lab = NULL;
    $id_careplan = NULL;

    $decodedResponse = json_decode($response);
    $entry = (is_object($decodedResponse) && isset($decodedResponse->entry) && is_array($decodedResponse->entry)) ? $decodedResponse->entry : [];
    $index = '';
    foreach ((array) $entry as $key => $value) {
      $resourceType = (isset($value->response) && isset($value->response->resourceType)) ? $value->response->resourceType : null;
      if ($resourceType === null) {
        continue;
      }
      $index = $index . ' { ' . $key . '. ' . $resourceType . ' } ';
      if ($resourceType == 'Encounter') {
        $id_encounter = $value->response->resourceID;
      }
      if ($resourceType == 'Condition') {
        $id_condition = $value->response->resourceID;
      }
      if ($resourceType == 'Observation') {
        if (!empty($respiratory_json && $temperatur_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_temp = $value->response->resourceID;
          }
          if ($key == '3') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json && $temperatur_json) && empty($heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_temp = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json && $heart_rate_json) && empty($temperatur_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($temperatur_json && $heart_rate_json) && empty($respiratory_json)) {
          if ($key == '1') {
            $id_observation_temp = $value->response->resourceID;
          }
          if ($key == '2') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
        if (!empty($respiratory_json) && empty($temperatur_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_respiratory = $value->response->resourceID;
          }
        }
        if (!empty($temperatur_json) && empty($respiratory_json && $heart_rate_json)) {
          if ($key == '1') {
            $id_observation_temp = $value->response->resourceID;
          }
        }
        if (!empty($heart_rate_json) && empty($respiratory_json && $temperatur_json)) {
          if ($key == '1') {
            $id_observation_nadi = $value->response->resourceID;
          }
        }
      }
      if ($resourceType == 'Procedure') {
        $id_procedure = $value->response->resourceID;
      }
      if ($resourceType == 'Composition') {
        $id_composition = $value->response->resourceID;
      }
      if ($resourceType == 'Medication') {
        $id_medication_for_request = $value->response->resourceID;
      }
      if ($resourceType == 'MedicationRequest') {
        $id_medication_request = $value->response->resourceID;
      }
      if ($resourceType == 'MedicationDispense') {
        $id_medication_dispense = $value->response->resourceID;
      }
      if ($resourceType == 'ClinicalImpression') {
        $id_clinical_impression = $value->response->resourceID;
      }
      if ($resourceType == 'ServiceRequest') {
        $id_service_request_lab = $value->response->resourceID;
      }
      if ($resourceType == 'Specimen') {
        $id_specimen_lab = $value->response->resourceID;
      }
      if ($resourceType == 'Observation' && $observation_lab_json_decode) {
        $id_observation_lab = $value->response->resourceID;
      }
      if ($resourceType == 'DiagnosticReport') {
        $id_diagnostic_report_lab = $value->response->resourceID;
      }
      if ($resourceType == 'CarePlan') {
        $id_careplan = $value->response->resourceID;
      }
    }

    $pesan = 'Gagal mengirim pasien dengan No Rawat : ' . $no_rawat . ' ke platform Satu Sehat!!';
    if ($id_encounter) {
      $this->db('mlite_satu_sehat_response')->save([
        'no_rawat' => $no_rawat,
        'id_encounter' => $id_encounter,
        'id_condition' => $id_condition,
        'id_observation_ttvrespirasi' => $id_observation_respiratory,
        'id_observation_ttvsuhu' => $id_observation_temp,
        'id_observation_ttvnadi' => $id_observation_nadi,
        'id_procedure' => $id_procedure,
        'id_composition' => $id_composition,
        'id_medication_request' => $id_medication_request,
        'id_medication_dispense' => $id_medication_dispense,
        'id_clinical_impression' => $id_clinical_impression,
        'id_lab_pk_request' => $id_service_request_lab,
        'id_lab_pk_specimen' => $id_specimen_lab,
        'id_lab_pk_observation' => $id_observation_lab,
        'id_lab_pk_diagnostic' => $id_diagnostic_report_lab,
        'id_careplan' => $id_careplan,
      ]);
      $pesan = 'Sukses mengirim pasien dengan No Rawat : ' . $no_rawat . ' ' . $index . ' ke platform Satu Sehat!! ';
    }

    curl_close($curl);

    if ($param == "all") {
      return json_decode($response);
    } else {
      echo $this->draw('encounter.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
      exit();
    }
  }

  public function getCondition($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->where('prioritas', '1')
      ->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $kd_penyakit = $diagnosa_pasien['kd_penyakit'] ?? null;
    $nm_penyakit = $diagnosa_pasien['nm_penyakit'] ?? null;
    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    if ($ihs_patient === '' || !$kd_penyakit || !$nm_penyakit || !$encounter_id) {
      $error = [
        'error' => 'Data tidak lengkap untuk Condition',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'kd_penyakit' => !$kd_penyakit ? 'missing' : 'ok',
          'nm_penyakit' => !$nm_penyakit ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('condition.html', ['pesan' => 'Gagal mengirim condition platform Satu Sehat!!', 'response' => htmlspecialchars_array($response)]);
      } else {
        echo $response;
      }
      exit();
    }

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Condition',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
       "resourceType": "Condition",
       "clinicalStatus": {
          "coding": [
             {
                "system": "http://terminology.hl7.org/CodeSystem/condition-clinical",
                "code": "active",
                "display": "Active"
             }
          ]
       },
       "category": [
          {
             "coding": [
                {
                   "system": "http://terminology.hl7.org/CodeSystem/condition-category",
                   "code": "encounter-diagnosis",
                   "display": "Encounter Diagnosis"
                }
             ]
          }
       ],
       "code": {
          "coding": [
             {
                "system": "http://hl7.org/fhir/sid/icd-10",
                "code": "' . $kd_penyakit . '",
                "display": "' . $nm_penyakit . '"
             }
          ]
       },
       "subject": {
          "reference": "Patient/' . $ihs_patient . '",
          "display": "' . $nama_pasien . '"
       },
       "encounter": {
          "reference": "Encounter/' . $encounter_id . '",
          "display": "' . $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi . '"
       }
    }',
    ));

    $response = curl_exec($curl);


    $decoded = json_decode($response);
    $id_condition = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim condition platform Satu Sehat!!';
    if ($id_condition) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_condition' => $id_condition
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_condition' => $id_condition
          ]);
      }
      $pesan = 'Sukses mengirim condition platform Satu Sehat!!';
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('condition.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  public function getObservation($no_rawat, $ttv, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }
    $__pracResp = $this->getPractitioner($no_ktp_dokter);
    $__pracJson = json_decode($__pracResp);
    $practitioner_id = '';
    if (is_object($__pracJson) && isset($__pracJson->entry) && is_array($__pracJson->entry) && isset($__pracJson->entry[0]) && isset($__pracJson->entry[0]->resource) && isset($__pracJson->entry[0]->resource->id)) {
      $practitioner_id = $__pracJson->entry[0]->resource->id;
    }
    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    $pemeriksaan = $this->db('pemeriksaan_ralan')
      ->where('no_rawat', $no_rawat)
      ->limit(1)
      ->desc('tgl_perawatan')
      ->oneArray();

    if ($status_lanjut == 'Ranap') {
      $pemeriksaan = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat)
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();
    }

    $ttv_hl7_code = '';
    $ttv_hl7_display = '';
    $ttv_loinc_code = '';
    $ttv_loinc_display = '';
    $ttv_unitsofmeasure_value = '';
    $ttv_unitsofmeasure_unit = '';
    $ttv_unitsofmeasure_code = '';

    if ($ttv == 'nadi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8867-4';
      $ttv_loinc_display = 'Heart rate';
      $val = isset($pemeriksaan['nadi']) ? trim((string) $pemeriksaan['nadi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['nadi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'beats/minute';
      $ttv_unitsofmeasure_code = '/min';
    }

    if ($ttv == 'respirasi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '9279-1';
      $ttv_loinc_display = 'Respiratory rate';
      $val = isset($pemeriksaan['respirasi']) ? trim((string) $pemeriksaan['respirasi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['respirasi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'breaths/minute';
      $ttv_unitsofmeasure_code = '/min';
    }

    if ($ttv == 'suhu') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8310-5';
      $ttv_loinc_display = 'Body temperature';
      $val = isset($pemeriksaan['suhu_tubuh']) ? trim((string) $pemeriksaan['suhu_tubuh']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['suhu_tubuh' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'degree Celsius';
      $ttv_unitsofmeasure_code = 'Cel';
    }

    if ($ttv == 'spo2') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '59408-5';
      $ttv_loinc_display = 'Oxygen saturation';
      $val = isset($pemeriksaan['spo2']) ? trim((string) $pemeriksaan['spo2']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['spo2' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'percent saturation';
      $ttv_unitsofmeasure_code = '%';
    }

    if ($ttv == 'gcs') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '9269-2';
      $ttv_loinc_display = 'Glasgow coma score total';
      $val = isset($pemeriksaan['gcs']) ? trim((string) $pemeriksaan['gcs']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['gcs' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_code = '{score}';
    }

    if ($ttv == 'tinggi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8302-2';
      $ttv_loinc_display = 'Body height';
      $val = isset($pemeriksaan['tinggi']) ? trim((string) $pemeriksaan['tinggi']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['tinggi' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'centimeter';
      $ttv_unitsofmeasure_code = 'cm';
    }

    if ($ttv == 'berat') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '29463-7';
      $ttv_loinc_display = 'Body weight';
      $val = isset($pemeriksaan['berat']) ? trim((string) $pemeriksaan['berat']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['berat' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'kilogram';
      $ttv_unitsofmeasure_code = 'kg';
    }

    if ($ttv == 'perut') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '8280-0';
      $ttv_loinc_display = 'Waist Circumference at umbilicus by Tape measure';
      $val = isset($pemeriksaan['lingkar_perut']) ? trim((string) $pemeriksaan['lingkar_perut']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['lingkar_perut' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      $ttv_unitsofmeasure_unit = 'centimeter';
      $ttv_unitsofmeasure_code = 'cm';
    }

    if ($ttv == 'tensi') {
      $ttv_hl7_code = 'vital-signs';
      $ttv_hl7_display = 'Vital Signs';
      $ttv_loinc_code = '35094-2';
      $ttv_loinc_display = 'Blood pressure panel';
      $bp = isset($pemeriksaan['tensi']) ? trim((string) $pemeriksaan['tensi']) : '';
      if ($bp === '' || strpos($bp, '/') === false) {
        $error = [
          'error' => 'Data tidak lengkap untuk Observation',
          'missing' => [
            'tensi' => 'missing'
          ]
        ];
        $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $sistole = strtok($bp, '/');
      $diastole = substr($bp, strpos($bp, '/') + 1);
      $ttv_unitsofmeasure_unit = 'mmHg';
      $ttv_unitsofmeasure_code = 'mm[Hg]';
    }

    if ($ttv == 'kesadaran') {
      $ttv_hl7_code = 'exam';
      $ttv_hl7_display = 'Exam';
      $val = isset($pemeriksaan['kesadaran']) ? trim((string) $pemeriksaan['kesadaran']) : '';
      if ($val === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Observation', 'missing' => ['kesadaran' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
        } else {
          echo $response;
        }
        exit();
      }
      $ttv_unitsofmeasure_value = $val;
      if ($val === 'Somnolence') {
        $ttv_unitsofmeasure_value = 'Voice';
      } elseif ($val === 'Sopor') {
        $ttv_unitsofmeasure_value = 'Pain';
      } elseif ($val === 'Compos Mentis') {
        $ttv_unitsofmeasure_value = 'Alert';
      }
    }

    if ($ihs_patient === '' || !$encounter_id || $practitioner_id === '') {
      $error = [
        'error' => 'Data tidak lengkap untuk Observation',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok',
          'practitioner_id' => $practitioner_id === '' ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array('Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!'), 'response' => htmlspecialchars_array($response)]);
      } else {
        echo $response;
      }
      exit();
    }

    $curl = curl_init();

    if ($ttv == 'kesadaran') {
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => '{
          "resourceType": "Observation",
          "status": "final",
          "category": [
              {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                          "code": "' . $ttv_hl7_code . '",
                          "display": "' . $ttv_hl7_display . '"
                      }
                  ]
              }
          ],
          "code": {
              "coding": [
                  {
                      "system": "http://snomed.info/sct",
                      "code": "1104441000000107",
                      "display": "ACVPU (Alert Confusion Voice Pain Unresponsive) scale score"
                  }
              ]
          },
          "subject": {
              "reference": "Patient/' . $ihs_patient . '"
          },
          "performer": [
              {
                  "reference": "Practitioner/' . $practitioner_id . '"
              }
          ],
          "encounter": {
              "reference": "Encounter/' . $encounter_id . '",
              "display": "Pemeriksaan fisik ' . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi . '"
          },
          "effectiveDateTime": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "issued": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "valueCodeableConcept": {
              "text": "' . $ttv_unitsofmeasure_value . '"
          }
        }',
      ));
    } elseif ($ttv == 'tensi') {
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => '{
          "resourceType": "Observation",
          "status": "final",
          "category": [
              {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                          "code": "' . $ttv_hl7_code . '",
                          "display": "' . $ttv_hl7_display . '"
                      }
                  ]
              }
          ],
          "code": {
            "coding": [
                {
                    "system": "http://loinc.org",
                    "code": "' . $ttv_loinc_code . '",
                    "display": "' . $ttv_loinc_display . '"
                }
            ],
            "text": "Blood pressure systolic & diastolic"
          },
          "subject": {
              "reference": "Patient/' . $ihs_patient . '"
          },
          "performer": [
              {
                  "reference": "Practitioner/' . $practitioner_id . '"
              }
          ],
          "encounter": {
              "reference": "Encounter/' . $encounter_id . '",
              "display": "Pemeriksaan fisik ' . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi . '"
          },
          "effectiveDateTime": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "issued": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "component": [
            {
              "code": {
                "coding": [
                    {
                        "system": "http://loinc.org",
                        "code": "8480-6",
                        "display": "Systolic blood pressure"
                    }
                ]
              },
              "valueQuantity": {
                "value": ' . intval($sistole) . ',
                "unit": "' . $ttv_unitsofmeasure_unit . '",
                "system": "http://unitsofmeasure.org",
                "code": "' . $ttv_unitsofmeasure_code . '"
              }  
            }, 
            {
              "code": {
                "coding": [
                    {
                        "system": "http://loinc.org",
                        "code": "8462-4",
                        "display": "Diastolic blood pressure"
                    }
                ]
              },
              "valueQuantity": {
                "value": ' . intval($diastole) . ',
                "unit": "' . $ttv_unitsofmeasure_unit . '",
                "system": "http://unitsofmeasure.org",
                "code": "' . $ttv_unitsofmeasure_code . '"
              } 
            }
          ]
        }',
      ));
    } else {
      curl_setopt_array($curl, array(
        CURLOPT_URL => $this->fhirurl . '/Observation',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => '{
          "resourceType": "Observation",
          "status": "final",
          "category": [
              {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                          "code": "' . $ttv_hl7_code . '",
                          "display": "' . $ttv_hl7_display . '"
                      }
                  ]
              }
          ],
          "code": {
              "coding": [
                  {
                      "system": "http://loinc.org",
                      "code": "' . $ttv_loinc_code . '",
                      "display": "' . $ttv_loinc_display . '"
                  }
              ]
          },
          "subject": {
              "reference": "Patient/' . $ihs_patient . '"
          },
          "performer": [
              {
                  "reference": "Practitioner/' . $practitioner_id . '"
              }
          ],
          "encounter": {
              "reference": "Encounter/' . $encounter_id . '",
              "display": "Pemeriksaan fisik ' . $ttv . ' ' . $nama_pasien . ' tanggal ' . $tgl_registrasi . '"
          },
          "effectiveDateTime": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "issued": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . '' . $zonawaktu . '",
          "valueQuantity": {
              "value": ' . intval($ttv_unitsofmeasure_value) . ',
              "unit": "' . $ttv_unitsofmeasure_unit . '",
              "system": "http://unitsofmeasure.org",
              "code": "' . $ttv_unitsofmeasure_code . '"
          }
        }',
      ));
    }

    $response = curl_exec($curl);


    $decoded = json_decode($response);
    $id_observation = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!';
    if ($id_observation) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_observation_ttv' . $ttv . '' => $id_observation
          ]);
        $pesan = 'Sukses mengirim observation ttv ' . $ttv . ' ke platform Satu Sehat!!';
      }
    }

    curl_close($curl);
    if ($render) {
      echo $this->draw('observation.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  public function getMappingLab()
  {
    $this->_addHeaderFiles();
    $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')
      ->join('template_laboratorium', 'template_laboratorium.id_template = mlite_satu_sehat_mapping_lab.id_template')
      ->toArray();
    $template_laboratorium = $this->db('template_laboratorium')->toArray();
    return $this->draw('mapping.lab.html', ['mapping_lab_satu_sehat' => htmlspecialchars_array($mapping_lab), 'template_laboratorium' => htmlspecialchars_array($template_laboratorium)]);
  }

  public function getMappingRad()
  {
    $this->_addHeaderFiles();
    $mapping_rad = $this->db('mlite_satu_sehat_mapping_rad')
      ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = mlite_satu_sehat_mapping_rad.kd_jenis_prw')
      ->toArray();
    $jns_perawatan_radiologi = $this->db('jns_perawatan_radiologi')->toArray();
    return $this->draw('mapping.rad.html', ['mapping_rad_satu_sehat' => htmlspecialchars_array($mapping_rad), 'jns_perawatan_radiologi' => htmlspecialchars_array($jns_perawatan_radiologi)]);
  }

  public function getLookupMaster()
  {
    header('Content-type: application/json');
    $type = isset($_GET['type']) ? (string) $_GET['type'] : '';
    $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

    if ($q === '') {
      echo json_encode([]);
      exit();
    }

    $items = [];

    if ($type === 'loinc_lab') {
      $rows = $this->db('mlite_loinc_lab')
        ->like('Code', '%'.$q.'%')
        ->orLike('NamaPemeriksaan', '%'.$q.'%')
        ->orLike('Display', '%'.$q.'%')
        ->limit(50)
        ->toArray();

      foreach ($rows as $row) {
        $code = trim((string) ($row['Code'] ?? ''));
        $display = trim((string) ($row['NamaPemeriksaan'] ?? ($row['Display'] ?? '')));
        if ($code === '') continue;
        $items[] = [
          'value' => $code,
          'text' => '['.$code.'] '.($display !== '' ? $display : $code),
          'code' => $code,
          'display' => $display,
          'code_system' => 'http://loinc.org'
        ];
      }
    } elseif ($type === 'loinc_rad') {
      $rows = $this->db('mlite_loinc_radiologi')
        ->like('Code', '%'.$q.'%')
        ->orLike('NamaPemeriksaan', '%'.$q.'%')
        ->orLike('Display', '%'.$q.'%')
        ->limit(50)
        ->toArray();

      foreach ($rows as $row) {
        $code = trim((string) ($row['Code'] ?? ''));
        $display = trim((string) ($row['NamaPemeriksaan'] ?? ($row['Display'] ?? '')));
        if ($code === '') continue;
        $items[] = [
          'value' => $code,
          'text' => '['.$code.'] '.($display !== '' ? $display : $code),
          'code' => $code,
          'display' => $display,
          'code_system' => 'http://loinc.org',
          'body_site_code' => (string) ($row['BodySiteCode'] ?? ''),
          'body_site_display' => (string) ($row['BodySiteDisplay'] ?? ''),
          'body_site_code_system' => (string) ($row['BodySiteCodeSystem'] ?? '')
        ];
      }
    } elseif ($type === 'snomed') {
      $rows = $this->db('mlite_snomed')
        ->like('kode', '%'.$q.'%')
        ->orLike('istilah', '%'.$q.'%')
        ->limit(50)
        ->toArray();

      foreach ($rows as $row) {
        $code = trim((string) ($row['kode'] ?? ''));
        $display = trim((string) ($row['istilah'] ?? ''));
        if ($code === '') continue;
        $items[] = [
          'value' => $code,
          'text' => '['.$code.'] '.($display !== '' ? $display : $code),
          'code' => $code,
          'display' => $display,
          'code_system' => 'http://snomed.info/sct'
        ];
      }
    } elseif ($type === 'ktpl') {
      $rows = $this->db('mlite_ktpl')
        ->like('kode_ktpl', '%'.$q.'%')
        ->orLike('nama_ktpl', '%'.$q.'%')
        ->limit(50)
        ->toArray();

      foreach ($rows as $row) {
        $code = trim((string) ($row['kode_ktpl'] ?? ''));
        $display = trim((string) ($row['nama_ktpl'] ?? ''));
        if ($code === '') continue;
        $items[] = [
          'value' => $code,
          'text' => '['.$code.'] '.($display !== '' ? $display : $code),
          'kode_ktpl' => $code,
          'nama_ktpl' => $display
        ];
      }
    } elseif ($type === 'kfa') {
      $rows = $this->db('mlite_kfa')
        ->like('kode_kfa', '%'.$q.'%')
        ->orLike('nama_kfa', '%'.$q.'%')
        ->limit(50)
        ->toArray();

      foreach ($rows as $row) {
        $code = trim((string) ($row['kode_kfa'] ?? ''));
        $display = trim((string) ($row['nama_kfa'] ?? ''));
        if ($code === '') continue;
        $items[] = [
          'kode_kfa' => $code,
          'nama_kfa' => $display,
          'text' => '['.$code.'] '.($display !== '' ? $display : $code),
          'kode_bahan' => (string) ($row['kode_bahan'] ?? ''),
          'nama_bahan' => (string) ($row['nama_bahan'] ?? ''),
          'numerator' => (string) ($row['numerator'] ?? ''),
          'satuan_num' => (string) ($row['satuan_num'] ?? ''),
          'denominator' => (string) ($row['denominator'] ?? ''),
          'satuan_den' => (string) ($row['satuan_den'] ?? ''),
          'nama_satuan_den' => (string) ($row['nama_satuan_den'] ?? ''),
          'kode_sediaan' => (string) ($row['kode_sediaan'] ?? ''),
          'nama_sediaan' => (string) ($row['nama_sediaan'] ?? '')
        ];
      }
    }

    echo json_encode(htmlspecialchars_array($items), true);
    exit();
  }

  public function postSaveRad()
  {
    if (isset($_POST['simpan'])) {
      $query = $this->db('mlite_satu_sehat_mapping_rad')->save(
        [
          'kd_jenis_prw' => $_POST['kd_jenis_prw'],
          'code' => $_POST['code'],
          'system' => $_POST['code_system'],
          'display' => $_POST['display'],
          'sampel_code' => $_POST['sample_code'],
          'sampel_system' => $_POST['sample_system'],
          'sampel_display' => $_POST['sample_display']
        ]
      );

      if ($query) {
        $this->notify('success', 'Mapping radiologi telah disimpan');
      } else {
        $this->notify('danger', 'Mapping radiologi gagal disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_rad')
        ->where('kd_jenis_prw', $_POST['kd_jenis_prw'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping radiologi telah dihapus');
      } else {
        $this->notify('danger', 'Mapping radiologi gagal dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingrad']));
  }

  public function postSaveLab()
  {
    if (isset($_POST['simpan'])) {
      $id_template = (int) ($_POST['id_template'] ?? 0);
      $kd_jenis_prw = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
      if ($id_template <= 0) {
        $this->notify('danger', 'Perawatan belum dipilih');
        redirect(url([ADMIN, 'satu_sehat', 'mappinglab']));
      }
      if ($kd_jenis_prw === '') {
        $tpl = $this->db('template_laboratorium')->where('id_template', $id_template)->oneArray();
        $kd_jenis_prw = trim((string) ($tpl['kd_jenis_prw'] ?? ''));
      }
      $query = $this->db('mlite_satu_sehat_mapping_lab')->save(
        [
          'id_template' => $id_template,
          'kd_jenis_prw' => $kd_jenis_prw,
          'code' => $_POST['code'],
          'system' => $_POST['code_system'],
          'display' => $_POST['display'],
          'sampel_code' => $_POST['sample_code'],
          'sampel_system' => $_POST['sample_system'],
          'sampel_display' => $_POST['sample_display']
        ]
      );

      if ($query) {
        $this->notify('success', 'Mapping laboratorium telah disimpan');
      } else {
        $this->notify('danger', 'Mapping laboratorium gagal disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $id_template = (int) ($_POST['id_template'] ?? 0);
      if ($id_template <= 0) {
        $this->notify('danger', 'Perawatan belum dipilih');
        redirect(url([ADMIN, 'satu_sehat', 'mappinglab']));
      }
      $query = $this->db('mlite_satu_sehat_mapping_lab')
        ->where('id_template', $id_template)
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping laboratorium telah dihapus');
      } else {
        $this->notify('danger', 'Mapping laboratorium gagal dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappinglab']));
  }

  public function postSaveDepartemen()
  {
    if (isset($_POST['simpan'])) {

      $get_id_organisasi_satusehat = json_decode($this->getOrganization($_POST['dep_id']));

      if ($get_id_organisasi_satusehat->issue[0]->code == 'duplicate') {

        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $this->fhirurl . '/Organization?partof=' . $this->organizationid,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'GET',
        ));

        $response = curl_exec($curl);

        curl_close($curl);

        $get_id_organisasi_satusehat = json_decode($response);
        $get_id_organisasi_satusehat = json_encode($get_id_organisasi_satusehat, true);
        // echo $get_id_organisasi_satusehat;

        foreach (json_decode($get_id_organisasi_satusehat)->entry as $item) {
          if ($item->resource->identifier[0]->value == $_POST['dep_id']) {
            $id_organisasi_satusehat = $item->resource->id;
            echo $id_organisasi_satusehat;
          }
        }
      }

      if ($id_organisasi_satusehat != '') {
        $query = $this->db('mlite_satu_sehat_departemen')->save(
          [
            'dep_id' => $_POST['dep_id'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping departemen telah disimpan');
        } else {
          $this->notify('danger', 'Mapping departemen gagal disimpan');
        }
      }
    }

    if (isset($_POST['update'])) {
      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('id_organisasi_satusehat', $_POST['id_organisasi_satusehat'])->oneArray();
      $query = $this->db('mlite_satu_sehat_departemen')
        ->where('id_organisasi_satusehat', $mlite_satu_sehat_departemen['id_organisasi_satusehat'])
        ->save(
          [
            'dep_id' => $_POST['dep_id']
          ]
        );
      if ($query) {
        $this->notify('success', 'Mapping departemen telah disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_departemen')
        ->where('id_organisasi_satusehat', $_POST['id_organisasi_satusehat'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping departemen telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'departemen']));
  }

  public function getProcedure($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $prosedur_pasien = $this->db('prosedur_pasien')
      ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
      ->where('no_rawat', $no_rawat)
      ->where('prosedur_pasien.status', $status_lanjut)
      ->where('prioritas', '1')
      ->oneArray();

    $pemeriksaan_ralan = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->oneArray();

    if (!is_array($prosedur_pasien) || !isset($prosedur_pasien['kode']) || !isset($prosedur_pasien['deskripsi_panjang'])) {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['prosedur_pasien.kode' => 'missing', 'prosedur_pasien.deskripsi_panjang' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }

    $kode_icd9 = $prosedur_pasien['kode'];
    $deskripsi_icd9 = $prosedur_pasien['deskripsi_panjang'];

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Procedure', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('procedure.html', ['pesan' => 'Gagal mengirim procedure platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];
    $tgl_pulang = isset_or($mlite_billing['tgl_billing'], $pemeriksaan_ralan['tgl_perawatan']);
    $jam_pulang = isset_or($mlite_billing['jam_billing'], $pemeriksaan_ralan['jam_rawat']);

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
    }

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Procedure',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => '{
        "resourceType": "Procedure", 
        "status": "completed",
        "category": {
            "coding": [
                {
                    "system": "http://snomed.info/sct", 
                    "code": "103693007", 
                    "display": "Diagnostic procedure"
                }
            ], 
            "text":"Diagnostic procedure"
        }, 
        "code": {
            "coding": [
                {
                    "system": "http://hl7.org/fhir/sid/icd-9-cm", 
                    "code": "' . $kode_icd9 . '", 
                    "display": "' . $deskripsi_icd9 . '"
                
                }
            ]
        }, 
        "subject": {
            "reference": "Patient/' . $id_pasien . '", 
            "display": "' . $nama_pasien . '"
        }, 
        "encounter": {
            "reference": "Encounter/' . $id_encounter . '", 
            "display": "Prosedur kepada ' . $nama_pasien . ' selama ' . $kunjungan . ' dari tanggal ' . $tgl_registrasi . 'T' . $jam_reg . '' . $zonawaktu . ' sampai ' . $tgl_pulang . 'T' . $jam_pulang . '' . $zonawaktu . '"
        }, 
        "performedPeriod": {
            "start": "' . $tgl_registrasi . 'T' . $jam_reg . '' . $zonawaktu . '",
            "end": "' . $tgl_pulang . 'T' . $jam_pulang . '' . $zonawaktu . '"
        }
      }',
    ));

    $response = curl_exec($curl);

    $id_procedure = isset(json_decode($response)->id) ? json_decode($response)->id : null;
    $pesan = 'Gagal mengirim procedure platform Satu Sehat!!';
    if ($id_procedure) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_procedure' => $id_procedure
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_procedure' => $id_procedure
          ]);
      }
      $pesan = 'Sukses mengirim procedure platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo $response;
    if ($render) {
      echo $this->draw('procedure.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      $data = json_decode($response);
      echo $data ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $response;
    }
    exit();
  }

  public function getDietGizi($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Diet Gizi', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim diet gizi platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    $date = date('Y-m-d');
    $time = date('H:i:s');

    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $adime_gizi = $this->db('catatan_adime_gizi')->where('no_rawat', $no_rawat)->oneArray();
    $instruksi = isset_or($adime_gizi['instruksi'], '');

    $curl = curl_init();

    $data = '{
      "resourceType" : "Composition",
      "identifier" : {
          "system" : "http://sys-ids.kemkes.go.id/composition/' . $this->organizationid . '",
          "value" : "' . $no_rawat . '"
      },
      "status" : "final",
      "type" : {
          "coding" : [
              {
                  "system" : "http://loinc.org",
                  "code" : "18842-5",
                  "display" : "Discharge summary"
              }
          ]
      },
      "category" : [
          {
              "coding" : [
                  {
                      "system" : "http://loinc.org",
                      "code" : "LP173421-1",
                      "display" : "Report"
                  }
              ]
          }
      ],
      "subject" : {
          "reference" : "Patient/' . $id_pasien . '",
          "display" : "' . $nama_pasien . '"
      },
      "encounter" : {
          "reference" : "Encounter/' . $id_encounter . '", 
          "display" : "Kunjungan ' . $nama_pasien . ' pada tanggal ' . $tgl_registrasi . ' dengan nomor kunjungan ' . $no_rawat . '"
      },
      "date" : "' . $date . 'T' . $time . '' . $zonawaktu . '", 
      "author" : [
          {
              "reference" : "Practitioner/' . $id_dokter['practitioner_id'] . '",
              "display" : "' . $nama_dokter . '"
          }
      ],
      "title" : "Modul Gizi",
      "custodian" : {
          "reference" : "Organization/' . $this->organizationid . '" 
      },
      "section" : [
          {
              "code" : {
                  "coding" : [
                      {
                          "system" : "http://loinc.org",
                          "code" : "42344-2",
                          "display" : "Discharge diet (narrative)"
                      }
                  ]
              },
              "text" : {
                  "status" : "additional",
                  "div" : "' . $instruksi . '"
              }
          }
      ]
    }';

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/Composition',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data
    ));

    $response = curl_exec($curl);

    $id_composition = isset_or(json_decode($response)->id, '');
    $pesan = 'Gagal mengirim composition platform Satu Sehat!!';
    if ($id_composition) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition' => $id_composition
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_composition' => $id_composition
          ]);
      }
      $pesan = 'Sukses mengirim id_composition platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo $response;
    // echo '<pre>' . $data . '</pre>';
    if ($render) {
      echo $this->draw('dietgizi.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getQuestionnaire($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Diet Gizi', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('dietgizi.html', ['pesan' => 'Gagal mengirim diet gizi platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    $date = date('Y-m-d');
    $time = date('H:i:s');

    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $adime_gizi = $this->db('catatan_adime_gizi')->where('no_rawat', $no_rawat)->oneArray();
    $instruksi = isset_or($adime_gizi['instruksi'], '');

    $catatan_perawatan = $this->db('catatan_perawatan')->where('no_rawat', $no_rawat)->where('kd_dokter', $kd_dokter)->where('catatan', 'KPS')->oneArray();

    $curl = curl_init();

    $data = '{
        "resourceType": "QuestionnaireResponse",
        "questionnaire": "https://fhir.kemkes.go.id/Questionnaire/Q0002",
        "status": "completed",
        "subject": {
            "reference" : "Patient/' . $id_pasien . '",
            "display" : "' . $nama_pasien . '"
        },
        "encounter": {
            "reference" : "Encounter/' . $id_encounter . '"
        },
        "authored": "' . $catatan_perawatan['tanggal'] . 'T' . $catatan_perawatan['jam'] . '' . $zonawaktu . '",
        "author": {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '"
        },
        "source": {
            "reference": "Patient/' . $id_pasien . '"
        },
        "item": [
            {
                "linkId": "1",
                "text": "Status Kesejahteraan",
                "answer": [
                    {
                        "valueString": "Keluarga Pra Sejahtera (KPS)"
                    }
                ]
            }
        ]
    }';

    // echo '<pre>' . $data . '</pre>';

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/QuestionnaireResponse',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data
    ));

    $response = curl_exec($curl);

    $id_questionnaire = isset_or(json_decode($response)->id, '');
    $pesan = 'Gagal mengirim questionnaire response platform Satu Sehat!!';
    if ($id_questionnaire) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_questionnaire' => $id_questionnaire
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_questionnaire' => $id_questionnaire
          ]);
      }
      $pesan = 'Sukses mengirim questionnaire response platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo $response;
    // echo '<pre>' . $data . '</pre>';
    if ($render) {
      echo $this->draw('questionnaire.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getVaksin($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);

    // Data resep dan mapping obat
    $row['medications'] = $this->db('resep_obat')
      ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
      ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
      ->where('mlite_satu_sehat_mapping_obat.type', 'vaksin')
      ->where('no_rawat', $no_rawat)
      ->toArray();

    // Data pasien dan dokter
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Vaksin', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('vaksin.html', ['pesan' => 'Gagal mengirim vaksin platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }
    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    foreach ($row['medications'] as $i => $obat) {
      $medReqId = $this->gen_uuid();
      $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
      $medUuid = "urn:uuid:" . $this->gen_uuid();
      $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
      if (is_string($obat['satuan_den']) && ctype_digit($obat['satuan_den'])) {
        $system_cek = 'http://snomed.info/sct';
      }

      // Parsing aturan pakai
      if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
        $frequency = (int) $m[0][0];
        $doseValue = (int) $m[0][1];
      } else {
        $frequency = 1;
        $doseValue = 1;
      }

      // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
      // $startDate = $obat['tgl_peresepan'];
      // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

      // $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $kd_poli)->oneArray();
      $databarang = $this->db('databarang')->where('kode_brng', $obat['kode_brng'])->oneArray();
      $gudangbarang = $this->db('gudangbarang')->where('kode_brng', $obat['kode_brng'])->where('kd_bangsal', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();
      // $batch['no_batch'] = '121212';

      $batch['no_batch'] = !empty($gudangbarang['no_batch']) 
          ? $gudangbarang['no_batch'] 
          : 'BATCH-' . date('YmdHis');

      $data = '{
        "resourceType": "Immunization",
        "status": "completed",
        "vaccineCode": {
            "coding": [
                {
                    "system": "http://sys-ids.kemkes.go.id/kfa",
                    "code": "' . $obat['kode_kfa'] . '",
                    "display": "' . $obat['nama_kfa'] . '"
                }
            ]
        },
        "patient": {
            "reference": "Patient/' . $id_pasien . '"
        },
        "encounter": {
            "reference": "Encounter/' . $id_encounter . '"
        },
        "occurrenceDateTime": "' . $obat['tgl_perawatan'] . 'T' . $obat['jam'] . '' . $zonawaktu . '",
        "expirationDate": "' . $databarang['expire'] . '",
        "recorded": "' . $obat['tgl_perawatan'] . 'T' . $obat['jam'] . '' . $zonawaktu . '",
        "primarySource": true,
        "location": {
            "reference": "Location/' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] . '",
            "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
        },
        "lotNumber": "' . $batch['no_batch'] . '",
        "route": {
            "coding": [
                {
                      "system": "http://www.whocc.no/atc",  
                      "code": "' . $obat['kode_route'] . '",
                      "display": "' . $obat['nama_route'] . '"
                }
            ]
        },
        "doseQuantity": {
            "value": ' . (int) $obat['jml'] . ',
            "unit": "' . $obat['satuan_num'] . '",
            "system": "' . $obat['system_num'] . '",
            "code": "' . $obat['satuan_num'] . '"
        },
        "performer": [
            {
                "function": {
                    "coding": [
                        {
                            "system": "http://terminology.hl7.org/CodeSystem/v2-0443",
                            "code": "AP",
                            "display": "Administering Provider"
                        }
                    ]
                },
                "actor": {
                    "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '"
                }
            }
        ],
        "reasonCode": [
            {
                "coding": [
                    {
                        "system": "http://terminology.kemkes.go.id/CodeSystem/immunization-reason",
                        "code": "IM-Program",
                        "display" : "Imunisasi Program"
                    }
                ]
            }
        ],
        "protocolApplied" : [
            {
                "doseNumberPositiveInt" : ' . (int) $doseValue . '
            }
        ]
      }';

      $url = $this->fhirurl . '/Immunization';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data,
      ));

      $response = curl_exec($curl);

      $id_immunization = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim vaksin/imunisasi platform Satu Sehat!!';
      if ($id_immunization) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_immunization' => $id_immunization
          ]);
        $pesan = 'Sukses mengirim vaksin/imunisasi platform Satu Sehat!!';
      }

      curl_close($curl);

      // echo '<pre>'. $data. '</pre>';

    }

    if ($render) {
      echo $this->draw('vaksin.html', ['pesan' => htmlspecialchars_array(isset($pesan) ? $pesan : ''), 'response' => htmlspecialchars_array(isset($response) ? $response : '')]);
    } else {
      echo isset($response) ? $response : '';
    }
    exit();
  }

  public function getClinicalImpression($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    $no_rawat = revertNoRawat($no_rawat);

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan_ralan = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->oneArray();

    $keluhan = isset_or($pemeriksaan_ralan['keluhan'], '');
    $pemeriksaan = isset_or($pemeriksaan_ralan['pemeriksaan'], '');
    $penilaian = isset_or($pemeriksaan_ralan['penilaian'], '');
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $tgl_perawatan = isset_or($pemeriksaan_ralan['tgl_perawatan'], date('Y-m-d'));
    $jam_rawat = isset_or($pemeriksaan_ralan['jam_rawat'], date('H:i:s'));
    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
    $nama_dokter = $this->db('dokter')->where('kd_dokter', $kd_dokter)->oneArray();
    $id_condition = isset_or($mlite_satu_sehat_response['id_condition'], '');
    $diagnosa_pasien = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('prioritas', '1')
      ->oneArray();

    $kd_penyakit = isset_or($diagnosa_pasien['kd_penyakit'], '');
    $nm_penyakit = isset_or($diagnosa_pasien['nm_penyakit'], '');


    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $id_pasien = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $id_pasien = $__patientJson->entry[0]->resource->id;
    }
    if ($id_pasien === '') {
      $resp = json_encode(['error' => 'Data tidak lengkap untuk Clinical Impression', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('clinical.impression.html', ['pesan' => 'Gagal mengirim clinical impression platform Satu Sehat!!', 'response' => htmlspecialchars_array($resp)]);
      } else {
        echo $resp;
      }
      exit();
    }

    $id_encounter = $mlite_satu_sehat_response['id_encounter'];

    $data = '{
      "resourceType": "ClinicalImpression",
      "status": "completed",
      "description": "Evaluasi klinis untuk pasien dengan ' . $keluhan . ', ' . $pemeriksaan . '.",
      "subject": {
        "reference": "Patient/' . $id_pasien . '"
      },
      "encounter": {
        "reference": "Encounter/' . $id_encounter . '"
      },
      "effectiveDateTime": "' . $tgl_perawatan . 'T' . $jam_rawat . '' . $zonawaktu . '",
      "date": "' . $tgl_perawatan . 'T' . $jam_rawat . '' . $zonawaktu . '",
      "assessor": {
        "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '"
      },
      "summary": "' . $penilaian . '", 
      "finding": [
        {
          "itemCodeableConcept": {
            "coding": [
              {
                "system": "http://hl7.org/fhir/sid/icd-10",
                "code": "' . $kd_penyakit . '",
                "display": "' . $nm_penyakit . '"
              }
            ]
          },
          "itemReference": {
              "reference": "Condition/' . $id_condition . '" 
          }
        }
      ],
      "prognosisCodeableConcept": [
        {
          "coding": [
            {
              "system": "http://terminology.kemkes.go.id/CodeSystem/clinical-term",
              "code": "PR000001",
              "display": "Prognosis"
            }
          ]
        }
      ]
    }';

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/ClinicalImpression',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $data,
    ));

    $response = curl_exec($curl);

    $id_clinical_impression = isset(json_decode($response)->id) ? json_decode($response)->id : null;
    $pesan = 'Gagal mengirim clinical impression platform Satu Sehat!!';
    if ($id_clinical_impression) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_clinical_impression' => $id_clinical_impression
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_clinical_impression' => $id_clinical_impression
          ]);
      }
      $pesan = 'Sukses mengirim clinical impression platform Satu Sehat!!';
    }

    curl_close($curl);
    // echo '<pre>' . $data . '</pre>';

    if ($render) {
      echo $this->draw('clinical.impression.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getMedication(string $no_rawat = '', string $tipe = 'request', $render = true)
  {
    // Zona waktu
    $zonawaktu = match ($this->settings->get('satu_sehat.zonawaktu')) {
      'WITA' => '+08:00',
      'WIT' => '+09:00',
      default => '+07:00',
    };

    $kode_brng = $no_rawat;
    $no_rawat = revertNoRawat($no_rawat);

    if ($tipe === 'request') {

      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('mlite_satu_sehat_mapping_obat.type', 'obat')
        ->where('no_rawat', $no_rawat)
        ->toArray();

      if (count($row['medications']) === 0) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication Request', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if (ctype_digit($obat['satuan_den'])) {
          $system_cek = 'http://snomed.info/sct';
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $data = '{
              "resourceType": "MedicationRequest",
              "identifier": [
                  {
                      "system": "http://sys-ids.kemkes.go.id/prescription/' . $this->organizationid . '",
                      "use": "official",
                      "value": "' . $obat['no_resep'] . '"
                  },
                  {
                      "system": "http://sys-ids.kemkes.go.id/prescription-item/' . $this->organizationid . '",
                      "use": "official",
                      "value": "' . $obat['kode_brng'] . '"
                  }
              ],
              "status": "completed",
              "intent": "order",
              "category": [
                  {
                      "coding": [
                          {
                              "system": "http://terminology.hl7.org/CodeSystem/medicationrequest-category",
                              "code": "outpatient",
                              "display": "Outpatient"
                          }
                      ]
                  }
              ],
              "medicationReference": {
                  "reference": "Medication/' . $satu_sehat_mapping_obat['id_medication'] . '",
                  "display": "' . $obat['nama_kfa'] . '"
              },
              "subject": {
                  "reference": "Patient/' . $id_pasien . '",
                  "display": "' . $nm_pasien . '"
              },
              "encounter": {
                  "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
              },
              "authoredOn": "' . $obat['tgl_peresepan'] . 'T' . $obat['jam_peresepan'] . '' . $zonawaktu . '",
              "requester": {
                  "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
                  "display": "' . $nm_dokter . '"
              },
              "dosageInstruction": [
                  {
                      "sequence": 1,
                      "patientInstruction": "' . $obat['aturan_pakai'] . '",
                      "timing": {
                          "repeat": {
                              "frequency": ' . $doseValue . ',
                              "period": 1,
                              "periodUnit": "d"
                          }
                      },
                      "route": {
                          "coding": [
                              {
                                  "system": "http://www.whocc.no/atc",
                                  "code": "' . $obat['kode_route'] . '",
                                  "display": "' . $obat['nama_route'] . '"
                              }
                          ]
                      },
                      "doseAndRate": [
                          {
                              "doseQuantity": {
                                  "value": ' . $frequency . ',
                                  "unit": "' . $obat['satuan_den'] . '",
                                  "system": "' . $system_cek . '",
                                  "code": "' . $obat['satuan_den'] . '"
                              }
                          }
                      ]
                  }
              ],
              "dispenseRequest": {
                  "quantity": {
                      "value": ' . $obat['jml'] . ',
                      "unit": "' . $obat['satuan_den'] . '",
                      "system": "' . $system_cek . '",
                      "code": "' . $obat['satuan_den'] . '"
                  },
                  "performer": {
                      "reference": "Organization/' . $this->organizationid . '"
                  }
              }
            }';

        $url = $this->fhirurl . '/MedicationRequest';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_request = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication request platform Satu Sehat!!';
        if ($id_medication_request) {
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save([
              'id_medication_request' => $id_medication_request
            ]);
          $pesan = 'Sukses mengirim medication request platform Satu Sehat!!';
        }

        curl_close($curl);

        // echo '<pre>'. $data. '</pre>';

      }
    } else if ($tipe === 'dispense') {
      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('mlite_satu_sehat_mapping_obat.type', 'obat')
        ->where('no_rawat', $no_rawat)
        ->toArray();

      if (count($row['medications']) === 0) {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Medication Dispense', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('medication.html', ['pesan' => 'Gagal mengirim medication platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        $response = json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($render) {
          echo $this->draw('medication.html', ['pesan' => 'Gagal mengirim medication platform Satu Sehat!!', 'response' => $response]);
        } else {
          echo $response;
        }
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if (ctype_digit($obat['satuan_den'])) {
          $system_cek = 'http://snomed.info/sct';
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $data = '{
              "resourceType": "MedicationDispense",
              "identifier": [
                  {
                      "system": "http://sys-ids.kemkes.go.id/prescription/' . $this->organizationid . '",
                      "use": "official",
                      "value": "' . $obat['no_resep'] . '"
                  },
                  {
                      "system": "http://sys-ids.kemkes.go.id/prescription-item/' . $this->organizationid . '",
                      "use": "official",
                      "value": "' . $obat['kode_brng'] . '"
                  }
              ],
              "status": "completed",
              "category": {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category",
                          "code": "outpatient",
                          "display": "Outpatient"
                      }
                  ]
              },
              "medicationReference": {
                  "reference": "Medication/' . $satu_sehat_mapping_obat['id_medication'] . '",
                  "display": "' . $obat['nama_kfa'] . '"
              },
              "subject": {
                  "reference": "Patient/' . $id_pasien . '",
                  "display": "' . $nm_pasien . '"
              },
              "context": {
                  "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
              },
              "performer": [
                  {
                      "actor": {
                          "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
                          "display": "' . $nm_dokter . '"
                      }
                  }
              ],
              "location": {
                  "reference": "Location/' . $mlite_satu_sehat_lokasi['id_lokasi_satusehat'] . '",
                  "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
              },
              "authorizingPrescription": [{
                  "reference": "MedicationRequest/' . $mlite_satu_sehat_response['id_medication_request'] . '"
              }],
              "quantity": {
                  "system": "' . $system_cek . '",
                  "code": "' . $obat['satuan_den'] . '",
                  "value": ' . $obat['jml'] . '
              },
              "whenPrepared": "' . $obat['tgl_peresepan'] . 'T' . $obat['jam_peresepan'] . '' . $zonawaktu . '",
              "whenHandedOver": "' . $obat['tgl_perawatan'] . 'T' . $obat['jam'] . '' . $zonawaktu . '",
              "dosageInstruction": [
                  {
                      "sequence": 1,
                      "text": "' . $obat['aturan_pakai'] . '",
                      "timing": {
                          "repeat": {
                              "frequency": ' . $doseValue . ',
                              "period": 1,
                              "periodUnit": "d"
                          }
                      },
                      "route": {
                          "coding": [
                              {
                                  "system": "http://www.whocc.no/atc",
                                  "code": "' . $obat['kode_route'] . '",
                                  "display": "' . $obat['nama_route'] . '"
                              }
                          ]
                      },
                      "doseAndRate": [
                          {
                              "doseQuantity": {
                                  "value": ' . $frequency . ',
                                  "unit": "' . $obat['satuan_den'] . '",
                                  "system": "' . $system_cek . '",
                                  "code": "' . $obat['satuan_den'] . '"
                              }
                          }
                      ]
                  }
              ]
            }';

        $url = $this->fhirurl . '/MedicationDispense';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_dispense = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication dispense platform Satu Sehat!!';
        if ($id_medication_dispense) {
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save([
              'id_medication_dispense' => $id_medication_dispense
            ]);
          $pesan = 'Sukses mengirim medication dispense platform Satu Sehat!!';
        }

        curl_close($curl);

        // echo '<pre>'. $data. '</pre>';

      }
    } else if ($tipe === 'statement') {

      // Data resep dan mapping obat
      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep = resep_obat.no_resep')
        ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng = resep_dokter.kode_brng')
        ->where('mlite_satu_sehat_mapping_obat.type', 'obat')
        ->where('no_rawat', $no_rawat)
        ->toArray();

      if (count($row['medications']) === 0) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication Dispense', 'missing' => ['noresep' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();
      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }

      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Medication', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'farmasi'))->oneArray();

      foreach ($row['medications'] as $i => $obat) {
        $medReqId = $this->gen_uuid();
        $medId = $obat['no_resep'] . '' . $obat['kode_brng'];
        $medUuid = "urn:uuid:" . $this->gen_uuid();
        $system_cek = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';
        if (ctype_digit($obat['satuan_den'])) {
          $system_cek = 'http://snomed.info/sct';
        }

        // Parsing aturan pakai
        if (preg_match_all('/\d+/', $obat['aturan_pakai'], $m) && count($m[0]) >= 2) {
          $frequency = (int) $m[0][0];
          $doseValue = (int) $m[0][1];
        } else {
          $frequency = 1;
          $doseValue = 1;
        }

        // $duration = max(1, (int)round($obat['jml'] / $frequency / $doseValue));
        // $startDate = $obat['tgl_peresepan'];
        // $endDate = date('Y-m-d', strtotime("$startDate +{$duration} days"));

        $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $obat['kode_brng'])->oneArray();

        $data = '{
              "resourceType": "MedicationStatement",
              "identifier": [
                  {
                      "system": "http://sys-ids.kemkes.go.id/medicationstatement/' . $this->organizationid . '",
                      "use": "official",
                      "value": "' . $obat['no_resep'] . '-' . $obat['kode_brng'] . '"
                  }
              ],
              "status": "completed",
              "category": {
                  "coding": [
                      {
                          "system": "http://terminology.hl7.org/CodeSystem/medication-statement-category",
                          "code": "outpatient",
                          "display": "Outpatient"
                      }
                  ]
              },
              "medicationReference": {
                  "reference": "Medication/' . $satu_sehat_mapping_obat['id_medication'] . '",
                  "display": "' . $obat['nama_kfa'] . '"
              },
              "subject": {
                  "reference": "Patient/' . $id_pasien . '",
                  "display": "' . $nm_pasien . '"
              },
              "dosage": [
                  {
                      "text": "' . $obat['aturan_pakai'] . '",
                      "timing": {
                          "repeat": {
                              "frequency": ' . $doseValue . ',
                              "period": 1,
                              "periodUnit": "d"
                          }
                      },
                      "route": {
                          "coding": [
                              {
                                  "system": "http://www.whocc.no/atc",
                                  "code": "' . $obat['kode_route'] . '",
                                  "display": "' . $obat['nama_route'] . '"
                              }
                          ]
                      },
                      "doseAndRate": [
                          {
                              "doseQuantity": {
                                  "value": ' . $frequency . ',
                                  "unit": "' . $obat['satuan_den'] . '",
                                  "system": "' . $system_cek . '",
                                  "code": "' . $obat['satuan_den'] . '"
                              }
                          }
                      ]
                  }
              ],
              "dateAsserted": "' . $obat['tgl_penyerahan'] . 'T' . $obat['jam_penyerahan'] . '' . $zonawaktu . '",
              "informationSource": {
                  "reference": "Patient/' . $id_pasien . '",
                  "display": "' . $nm_pasien . '"
              },
              "context": {
                  "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
              },
              "note": [{
                  "text": "Sudah dilakukan proses telaah obat oleh petugas dan obat sudah diserahkan ke pasien."
              }]
            }';

        // echo '<pre>'. $data. '</pre>';

        $url = $this->fhirurl . '/MedicationStatement';
        $curl = curl_init();

        curl_setopt_array($curl, array(
          CURLOPT_URL => $url,
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS => $data,
        ));

        $response = curl_exec($curl);

        $id_medication_statement = isset_or(json_decode($response)->id, '');
        $pesan = 'Gagal mengirim medication statement platform Satu Sehat!!';
        if ($id_medication_statement) {
          $this->db('mlite_satu_sehat_response')
            ->where('no_rawat', $no_rawat)
            ->save([
              'id_medication_statement' => $id_medication_statement
            ]);
          $pesan = 'Sukses mengirim medication statement platform Satu Sehat!!';
        }

        curl_close($curl);

      }
    } else if ($tipe == 'mapping') {
      $satu_sehat_mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->where('kode_brng', $kode_brng)->oneArray();
      $data = '{
              "resourceType": "Medication",
              "meta": {
                  "profile": [
                      "https://fhir.kemkes.go.id/r4/StructureDefinition/Medication"
                  ]
              },
              "identifier": [
                  {
                      "system" : "http://sys-ids.kemkes.go.id/medication/' . $this->organizationid . '",
                      "use": "official",
                      "value" : "' . $satu_sehat_mapping_obat['kode_brng'] . '"
                  }
              ],
              "code": {
                  "coding": [
                      {
                          "system": "http://sys-ids.kemkes.go.id/kfa",
                          "code": "' . $satu_sehat_mapping_obat['kode_kfa'] . '",
                          "display": "' . $satu_sehat_mapping_obat['nama_kfa'] . '"
                      }
                  ]
              },
              "status": "active",
              "form": {
                  "coding": [
                      {
                          "system": "http://terminology.kemkes.go.id/CodeSystem/medication-form",
                          "code": "' . $satu_sehat_mapping_obat['kode_sediaan'] . '",
                          "display": "' . $satu_sehat_mapping_obat['nama_sediaan'] . '"
                      }
                  ]
              },
              "extension": [
                  {
                      "url": "https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType",
                          "valueCodeableConcept": {
                          "coding": [
                              {
                                  "system": "http://terminology.kemkes.go.id/CodeSystem/medication-type",
                                  "code": "NC",
                                  "display": "Non-compound"
                              }
                          ]
                      }
                  }
              ]
        }';

      $url = $this->fhirurl . '/Medication';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $data,
      ));

      $response = curl_exec($curl);

      $id_medication = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim mapping medication platform Satu Sehat!!';
      if ($id_medication) {
        $this->db('mlite_satu_sehat_mapping_obat')
          ->where('kode_brng', $kode_brng)
          ->save([
            'id_medication' => $id_medication
          ]);
        $pesan = 'Sukses mengirim mapping medication platform Satu Sehat!!';
      }

      curl_close($curl);
    }

    if ($render) {
      echo $this->draw('medication.html', [
        'pesan' => htmlspecialchars_array(isset_or($pesan, '')),
        'response' => htmlspecialchars_array(isset_or($response, ''))
      ]);
    } else {
      echo isset($response) ? $response : '';
    }
    exit();
  }

  public function getLaboratory(string $no_rawat = '', string $tipe = 'request', $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }

    $permintaan_lab = $this->db('permintaan_lab')
      ->where('no_rawat', $no_rawat)
      ->oneArray();

    $no_rawat = revertNoRawat($no_rawat);
    $pesan = '';
    $response = '';
    $laboratory = '';

    if ($tipe == 'request') {

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_lab']) || !isset($row['permintaan_lab']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory request', 'missing' => ['permintaan_lab.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_lab'] = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('noorder', $row['permintaan_lab']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_lab']) || !isset($row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory request', 'missing' => ['permintaan_pemeriksaan_lab.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory request', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'laboratorium'))->oneArray();

      $laboratory = '
        {
          "resourceType": "ServiceRequest",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/servicerequest/' . $this->organizationid . '",
              "value": "' . $row['permintaan_pemeriksaan_lab']['noorder'] . '"
            }
          ],
          "status": "active",
          "intent": "order",
          "priority": "routine",
          "category": [
            {
              "coding": [
                {
                  "system": "http://snomed.info/sct",
                  "code": "108252007",
                  "display": "Laboratory procedure"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ],
            "text": "' . $row['permintaan_pemeriksaan_lab']['nm_perawatan'] . '"
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
          },
          "occurrenceDateTime": "' . $row['permintaan_lab']['tgl_permintaan'] . 'T' . $row['permintaan_lab']['jam_permintaan'] . $zonawaktu . '",
          "requester": {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
            "display": "' . $nm_dokter . '"  
          },
          "performer": [
            {
              "reference": "Organization/' . $mlite_satu_sehat_lokasi['id_organisasi_satusehat'] . '",
              "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
            }
          ],
          "reasonCode": [
            {
              "text": "' . $row['permintaan_lab']['diagnosa_klinis'] . '"
            }
          ]
        }
      ';

      $url = $this->fhirurl . '/ServiceRequest';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $this->getAccessToken()),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $laboratory,
      ));

      $response = curl_exec($curl);

      $id_laboratory_request = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim laboratory request lab PK platform Satu Sehat!!';
      if ($id_laboratory_request) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_lab_pk_request' => $id_laboratory_request
          ]);
        $pesan = 'Sukses mengirim laboratory request lab PK platform Satu Sehat!!';
      }

      curl_close($curl);

    }
    if ($tipe == 'specimen') {

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_lab']) || !isset($row['permintaan_lab']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory specimen', 'missing' => ['permintaan_lab.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_lab'] = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('noorder', $row['permintaan_lab']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_lab']) || !isset($row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory specimen', 'missing' => ['permintaan_pemeriksaan_lab.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory specimen', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }


      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'laboratorium'))->oneArray();

      $laboratory = '
        {
          "resourceType": "Specimen",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/specimen/' . $this->organizationid . '",
              "value": "' . $row['permintaan_pemeriksaan_lab']['noorder'] . '"
            }
          ],
          "status": "available",
          "type": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['sampel_system'], 'http://snomed.info/sct') . '",
                "code": "' . isset_or($mapping_lab['sampel_code'], '119364003') . '",
                "display": "' . isset_or($mapping_lab['sampel_display'], 'Serum specimen') . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '", 
            "display": "' . $nm_pasien . '"
          },
          "receivedTime": "' . $row['permintaan_lab']['tgl_permintaan'] . 'T' . $row['permintaan_lab']['jam_permintaan'] . $zonawaktu . '",
          "request": [
            {
              "reference": "ServiceRequest/' . $mlite_satu_sehat_response['id_lab_pk_request'] . '"
            }
          ]
        }
      ';

      // echo json_decode(json_encode($laboratory));

      $url = $this->fhirurl . '/Specimen';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $laboratory,
      ));

      $response = curl_exec($curl);

      $id_laboratory_specimen = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim laboratory specimen lab PK platform Satu Sehat!!';
      if ($id_laboratory_specimen) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_lab_pk_specimen' => $id_laboratory_specimen
          ]);
        $pesan = 'Sukses mengirim laboratory specimen lab PK platform Satu Sehat!!';
      }

      curl_close($curl);

    }
    if ($tipe == 'observation') {

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_lab']) || !isset($row['permintaan_lab']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory observation', 'missing' => ['permintaan_lab.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_lab'] = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('noorder', $row['permintaan_lab']['noorder'])
        ->oneArray();
      $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory observation', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }


      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'laboratorium'))->oneArray();

      $detail_periksa_lab = $this->db('detail_periksa_lab')
        ->where('no_rawat', $no_rawat)
        ->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])
        ->where('tgl_periksa', $row['permintaan_lab']['tgl_hasil'])
        ->where('jam', $row['permintaan_lab']['jam_hasil'])
        ->oneArray();

      $laboratory = '
        {
          "resourceType": "Observation",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/observation/' . $this->organizationid . '",
              "value": "' . $row['permintaan_pemeriksaan_lab']['noorder'] . '"
            }
          ],
          "status": "final",
          "category": [
            {
              "coding": [
                {
                  "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                  "code": "laboratory",
                  "display": "Laboratory"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "performer": [
            {
              "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
              "display": "' . $nm_dokter . '"  
            }
          ],
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '", 
            "display": "Hasil Pemeriksaan Lab ' . $row['permintaan_pemeriksaan_lab']['nm_perawatan'] . ' dengan No.Rawat ' . $no_rawat . ', Atas Nama Pasien ' . $nm_pasien . ', Nomor RM ' . $no_rkm_medis . ', Pada Tanggal ' . $row['permintaan_lab']['tgl_hasil'] . ' jam ' . $row['permintaan_lab']['jam_hasil'] . '"
          },
          "specimen": {
            "reference": "Specimen/' . $mlite_satu_sehat_response['id_lab_pk_specimen'] . '"
          }, 
          "effectiveDateTime": "' . $row['permintaan_lab']['tgl_hasil'] . 'T' . $row['permintaan_lab']['jam_hasil'] . $zonawaktu . '",
          "valueString": "Hasil Lab ' . $row['permintaan_pemeriksaan_lab']['nm_perawatan'] . ' dengan Nilai ' . isset_or($detail_periksa_lab['nilai'], '') . ' pada Tanggal ' . $row['permintaan_lab']['tgl_hasil'] . ' jam ' . $row['permintaan_lab']['jam_hasil'] . '"
        }
      ';

      // echo json_decode(json_encode($laboratory));

      $url = $this->fhirurl . '/Observation';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $laboratory,
      ));

      $response = curl_exec($curl);

      $id_laboratory_observation = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim laboratory observation lab PK platform Satu Sehat!!';
      if ($id_laboratory_observation) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_lab_pk_observation' => $id_laboratory_observation
          ]);
        $pesan = 'Sukses mengirim laboratory observation lab PK platform Satu Sehat!!';
      }

      curl_close($curl);

    }
    if ($tipe == 'diagnostic') {

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_lab']) || !isset($row['permintaan_lab']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory diagnostic report', 'missing' => ['permintaan_lab.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_lab'] = $this->db('permintaan_pemeriksaan_lab')
        ->join('jns_perawatan_lab', 'jns_perawatan_lab.kd_jenis_prw = permintaan_pemeriksaan_lab.kd_jenis_prw')
        ->where('noorder', $row['permintaan_lab']['noorder'])
        ->oneArray();
      $mapping_lab = $this->db('mlite_satu_sehat_mapping_lab')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();


      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Laboratory diagnostic report', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }


      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'laboratorium'))->oneArray();

      $detail_periksa_lab = $this->db('detail_periksa_lab')
        ->where('no_rawat', $no_rawat)
        ->where('kd_jenis_prw', $row['permintaan_pemeriksaan_lab']['kd_jenis_prw'])
        ->where('tgl_periksa', $row['permintaan_lab']['tgl_hasil'])
        ->where('jam', $row['permintaan_lab']['jam_hasil'])
        ->oneArray();

      $laboratory = '
        {
          "resourceType": "DiagnosticReport",
          "identifier": [
            {
              "system": "http://sys-ids.kemkes.go.id/diagnostic/' . $this->organizationid . '/lab",
              "use": "official",
              "value": "' . $row['permintaan_pemeriksaan_lab']['noorder'] . '"
            }
          ],
          "status": "final",
          "category": [
            {
              "coding": [
                {
                  "system": "http://terminology.hl7.org/CodeSystem/v2-0074",
                  "code": "LAB",
                  "display": "Laboratory"
                }
              ]
            }
          ],
          "code": {
            "coding": [
              {
                "system": "' . isset_or($mapping_lab['system'], 'http://loinc.org') . '",
                "code": "' . $mapping_lab['code'] . '",
                "display": "' . $mapping_lab['display'] . '"
              }
            ]
          },
          "subject": {
            "reference": "Patient/' . $id_pasien . '",
            "display": "' . $nm_pasien . '"
          },
          "encounter": {
            "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '" 
          },
          "effectiveDateTime": "' . $row['permintaan_lab']['tgl_hasil'] . 'T' . $row['permintaan_lab']['jam_hasil'] . $zonawaktu . '",
          "issued": "' . $row['permintaan_lab']['tgl_hasil'] . 'T' . $row['permintaan_lab']['jam_hasil'] . $zonawaktu . '",
          "performer": [
            {
              "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '", 
              "display": "' . $nm_dokter . '"
            }
          ],
          "specimen": [
            {
              "reference": "Specimen/' . $mlite_satu_sehat_response['id_lab_pk_specimen'] . '"
            }
          ],
          "result": [
            {
              "reference": "Observation/' . $mlite_satu_sehat_response['id_lab_pk_observation'] . '"
            }
          ],
          "basedOn": [
            {
              "reference": "ServiceRequest/' . $mlite_satu_sehat_response['id_lab_pk_request'] . '"
            }
          ],
          "conclusion": "Hasil pemeriksaan menunjukkan kadar glukosa darah tinggi, konsisten dengan diagnosis diabetes mellitus."
        }
      ';

      //  echo json_decode(json_encode($laboratory));

      $url = $this->fhirurl . '/DiagnosticReport';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $laboratory,
      ));

      $response = curl_exec($curl);

      $id_laboratory_diagnostic = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim laboratory diagnostic lab PK platform Satu Sehat!!';
      if ($id_laboratory_diagnostic) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_lab_pk_diagnostic' => $id_laboratory_diagnostic
          ]);
        $pesan = 'Sukses mengirim laboratory diagnostic lab PK platform Satu Sehat!!';
      }

      curl_close($curl);

    }
    ;

    if ($render) {
      echo $this->draw('laboratory.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getRadiology($no_rawat = '', $tipe = '', $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $pesan = '';
    $response = '';

    $radiologi = '';

    if ($tipe == 'request') {

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology request', 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_radiologi'] = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('noorder', $row['permintaan_radiologi']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_radiologi']) || !isset($row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology request', 'missing' => ['permintaan_pemeriksaan_radiologi.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_radiologi = $this->db('mlite_satu_sehat_mapping_rad')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology request', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'radiologi'))->oneArray();

      $radiologi = '{
        "resourceType": "ServiceRequest",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/acsn/' . $this->organizationid . '",
            "value": "' . $row['permintaan_radiologi']['noorder'] . '"
          }
        ],
        "status": "active",
        "intent": "order",
        "priority": "routine",
        "category": [
          {
            "coding": [
              {
                "system": "http://snomed.info/sct",
                "code": "363679005",
                "display": "Imaging"
              }
            ]
          }
        ],
        "code": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['system'], 'http://loinc.org') . '",
              "code": "' . $mapping_radiologi['code'] . '",
              "display": "' . $mapping_radiologi['display'] . '"
            }
          ], 
          "text": "' . $row['permintaan_pemeriksaan_radiologi']['nm_perawatan'] . '"
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "encounter": {
          "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '", 
          "display": "Permintaan ' . $row['permintaan_pemeriksaan_radiologi']['nm_perawatan'] . ' Atas nama ' . $nm_pasien . ' No.RM ' . $no_rkm_medis . ' No. Rawat ' . $no_rawat . ' pada tangga ' . $row['permintaan_radiologi']['tgl_permintaan'] . ' jam ' . $row['permintaan_radiologi']['jam_permintaan'] . '"
        },
        "occurrenceDateTime": "' . $row['permintaan_radiologi']['tgl_permintaan'] . 'T' . $row['permintaan_radiologi']['jam_permintaan'] . $zonawaktu . '",
        "requester": {
          "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
          "display": "' . $nm_dokter . '"  
        },
        "performer": [
          {
            "reference": "Organization/' . $mlite_satu_sehat_lokasi['id_organisasi_satusehat'] . '",
            "display": "' . $mlite_satu_sehat_lokasi['lokasi'] . '"
          }
        ],
        "reasonCode": [
          {
            "text": "Permintaan pemeriksaan radiologi dengan Accession Number ' . $row['permintaan_radiologi']['noorder'] . ' dan diagnosa klinis: ' . $row['permintaan_radiologi']['diagnosa_klinis'] . '"
          }
        ]
      }';

      // echo json_decode(json_encode($radiologi));

      $url = $this->fhirurl . '/ServiceRequest';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $radiologi,
      ));

      $response = curl_exec($curl);

      $id_radiologi_request = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim radiologi request platform Satu Sehat!!';
      if ($id_radiologi_request) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_rad_request' => $id_radiologi_request
          ]);
        $pesan = 'Sukses mengirim radiologi request platform Satu Sehat!!';
      }

      curl_close($curl);

    } elseif ($tipe == 'specimen') {
      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology specimen', 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_radiologi'] = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('noorder', $row['permintaan_radiologi']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_radiologi']) || !isset($row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology specimen', 'missing' => ['permintaan_pemeriksaan_radiologi.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_radiologi = $this->db('mlite_satu_sehat_mapping_rad')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology specimen', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }


      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'radiologi'))->oneArray();


      $radiologi = '{ 
        "resourceType": "Specimen",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/specimen/' . $this->organizationid . '",
            "value": "' . $row['permintaan_radiologi']['noorder'] . '"
          }
        ],
        "status": "available",
        "type": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['sampel_system'], 'http://snomed.info/sct') . '",
              "code": "' . isset_or($mapping_radiologi['sampel_code'], '') . '",
              "display": "' . isset_or($mapping_radiologi['sampel_display'], '') . '"
            }
          ]
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "receivedTime": "' . $row['permintaan_radiologi']['tgl_permintaan'] . 'T' . $row['permintaan_radiologi']['jam_permintaan'] . $zonawaktu . '",
        "request": [
          {
            "reference": "ServiceRequest/' . $mlite_satu_sehat_response['id_rad_request'] . '"
          }
        ]
      }';

      // echo json_decode(json_encode($radiologi));

      $url = $this->fhirurl . '/Specimen';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $radiologi,
      ));

      $response = curl_exec($curl);

      $id_radiologi_specimen = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim radiologi specimen platform Satu Sehat!!';
      if ($id_radiologi_specimen) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_rad_specimen' => $id_radiologi_specimen
          ]);
        $pesan = 'Sukses mengirim radiologi specimen platform Satu Sehat!!';
      }

      curl_close($curl);

    } elseif ($tipe == 'observation') {

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology result', 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_radiologi'] = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('noorder', $row['permintaan_radiologi']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_radiologi']) || !isset($row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology result', 'missing' => ['permintaan_pemeriksaan_radiologi.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_radiologi = $this->db('mlite_satu_sehat_mapping_rad')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])->oneArray();

      $hasil_radiologi = $this->db('hasil_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology observation', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'radiologi'))->oneArray();


      $radiologi = '{ 
        "resourceType": "Observation",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/observation/' . $this->organizationid . '",
            "value": "' . $row['permintaan_radiologi']['noorder'] . '"
          }
        ],
        "status": "final",
        "category": [
          {
            "coding": [
              {
                "system": "http://terminology.hl7.org/CodeSystem/observation-category",
                "code": "imaging",
                "display": "Imaging"
              }
            ]
          }
        ],
        "code": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['system'], 'http://loinc.org') . '",
              "code": "' . $mapping_radiologi['code'] . '",
              "display": "' . $mapping_radiologi['display'] . '"
            }
          ]
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "encounter": {
          "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
        },
        "effectiveDateTime": "' . $row['permintaan_radiologi']['tgl_hasil'] . 'T' . $row['permintaan_radiologi']['jam_hasil'] . $zonawaktu . '",
        "performer": [
          {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
            "display": "dr. ' . $nm_dokter . ', Sp.Rad"
          }
        ],
        "valueString": "' . isset_or($hasil_radiologi['hasil'], '') . '"
      }';


      // echo json_decode(json_encode($radiologi));

      $url = $this->fhirurl . '/Observation';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $radiologi,
      ));

      $response = curl_exec($curl);

      $id_radiologi_observation = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim radiologi observation platform Satu Sehat!!';
      if ($id_radiologi_observation) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_rad_observation' => $id_radiologi_observation
          ]);
        $pesan = 'Sukses mengirim radiologi observation platform Satu Sehat!!';
      }

      curl_close($curl);

    } elseif ($tipe == 'diagnostic') {

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology result', 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $row['permintaan_pemeriksaan_radiologi'] = $this->db('permintaan_pemeriksaan_radiologi')
        ->join('jns_perawatan_radiologi', 'jns_perawatan_radiologi.kd_jenis_prw = permintaan_pemeriksaan_radiologi.kd_jenis_prw')
        ->where('noorder', $row['permintaan_radiologi']['noorder'])
        ->oneArray();
      if (!is_array($row['permintaan_pemeriksaan_radiologi']) || !isset($row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])) {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radiology result', 'missing' => ['permintaan_pemeriksaan_radiologi.kd_jenis_prw' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }
      $mapping_radiologi = $this->db('mlite_satu_sehat_mapping_rad')->where('kd_jenis_prw', $row['permintaan_pemeriksaan_radiologi']['kd_jenis_prw'])->oneArray();

      $hasil_radiologi = $this->db('hasil_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();

      // Data pasien dan dokter
      $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
      $nm_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
      $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
      $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
      $nm_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
      $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->select('practitioner_id')
        ->where('kd_dokter', $kd_dokter)
        ->oneArray();

      $__patientResp = $this->getPatient($no_ktp_pasien);
      $__patientJson = json_decode($__patientResp);
      $id_pasien = '';
      if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
        $id_pasien = $__patientJson->entry[0]->resource->id;
      }
      if ($id_pasien === '') {
        echo json_encode(['error' => 'Data tidak lengkap untuk Radilogy diagnostic report', 'missing' => ['patient_id' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
      }

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $this->core->getSettings('satu_sehat', 'radiologi'))->oneArray();


      $radiologi = '{        
        "resourceType": "DiagnosticReport",
        "identifier": [
          {
            "system": "http://sys-ids.kemkes.go.id/diagnostic/' . $this->organizationid . '/rad",
            "value": "' . $row['permintaan_radiologi']['noorder'] . '"
          }
        ],
        "status": "final",
        "category": [
          {
            "coding": [
              {
                "system": "http://terminology.hl7.org/CodeSystem/v2-0074",
                "code": "RAD",
                "display": "Radiology"
              }
            ]
          }
        ],
        "code": {
          "coding": [
            {
              "system": "' . isset_or($mapping_radiologi['system'], 'http://loinc.org') . '",
              "code": "' . $mapping_radiologi['code'] . '",
              "display": "' . $mapping_radiologi['display'] . '"
            }
          ]
        },
        "subject": {
          "reference": "Patient/' . $id_pasien . '",
          "display": "' . $nm_pasien . '"
        },
        "encounter": {
          "reference": "Encounter/' . $mlite_satu_sehat_response['id_encounter'] . '"
        },
        "effectiveDateTime": "' . $row['permintaan_radiologi']['tgl_hasil'] . 'T' . $row['permintaan_radiologi']['jam_hasil'] . $zonawaktu . '",
        "issued": "' . $row['permintaan_radiologi']['tgl_hasil'] . 'T' . $row['permintaan_radiologi']['jam_hasil'] . $zonawaktu . '",
        "performer": [
          {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
            "display": "dr. ' . $nm_dokter . ', Sp.Rad"
          }
        ],
        "specimen": [
          {
            "reference": "Specimen/' . $mlite_satu_sehat_response['id_rad_specimen'] . '"
          }
        ],
        "result": [
          {
            "reference": "Observation/' . $mlite_satu_sehat_response['id_rad_observation'] . '"
          }
        ],
        "basedOn": [
          {
            "reference": "ServiceRequest/' . $mlite_satu_sehat_response['id_rad_request'] . '"
          }
        ]
      }';

      // echo json_decode(json_encode($radiologi));

      $url = $this->fhirurl . '/DiagnosticReport';
      $curl = curl_init();

      curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
        CURLOPT_CUSTOMREQUEST => 'POST',
        CURLOPT_POSTFIELDS => $radiologi,
      ));

      $response = curl_exec($curl);

      $id_radiologi_diagnostic = isset_or(json_decode($response)->id, '');
      $pesan = 'Gagal mengirim radiologi diagnostic platform Satu Sehat!!';
      if ($id_radiologi_diagnostic) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'id_rad_diagnostic' => $id_radiologi_diagnostic
          ]);
        $pesan = 'Sukses mengirim radiologi diagnostic platform Satu Sehat!!';
      }

      curl_close($curl);

    } elseif ($tipe == 'image') {

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $no_rawat)
        ->oneArray();
      if (!is_array($row['permintaan_radiologi']) || !isset($row['permintaan_radiologi']['noorder'])) {
        echo '<pre>' . json_encode(['error' => 'Data tidak lengkap untuk Radiology image', 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . '</pre>';
        exit();
      }
      $noorder = $row['permintaan_radiologi']['noorder'];

      if ($this->settings->get('satu_sehat.imaging') == 'mini_pacs') {

        // Cari study Mini PACS berdasarkan no_rawat
        $pacs_study = $this->db('mlite_mini_pacs_study')
          ->where('no_rawat', $no_rawat)
          ->oneArray();

        if (!$pacs_study) {
          $response = json_encode([
            'error' => 'Data study Mini PACS tidak ditemukan',
            'missing' => ['mlite_mini_pacs_study.no_rawat' => $no_rawat]
          ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
          $pesan = 'Gagal: Study Mini PACS tidak ditemukan untuk no_rawat ' . $no_rawat;
        } else {
          // Panggil SatusehatDicomClient langsung — hindari nested HTTP (504)
          try {
            require_once '../plugins/mini_pacs/SatusehatDicomClient.php';

            $config = [
              'base_url' => 'https://api-satusehat.kemkes.go.id',
              'client_key' => $this->core->getSettings('satu_sehat', 'clientid'),
              'secret_key' => $this->core->getSettings('satu_sehat', 'secretkey'),
              'organization_id' => $this->core->getSettings('satu_sehat', 'organizationid'),
            ];
            $client = new \Plugins\Mini_Pacs\SatusehatDicomClient($config);

            // Ambil series & instance pertama
            $pacs_series = $this->db('mlite_mini_pacs_series')
              ->where('study_id', $pacs_study['id'])
              ->oneArray();

            if (!$pacs_series) {
              throw new \Exception('Series Mini PACS tidak ditemukan untuk study_id ' . $pacs_study['id']);
            }

            $pacs_instance = $this->db('mlite_mini_pacs_instance')
              ->where('series_id', $pacs_series['id'])
              ->oneArray();

            if (!$pacs_instance ) {
              throw new \Exception('File DICOM tidak ditemukan atau belum dikonversi');
            }

            // 1. Upload DICOM
            $upload = $client->uploadDicom($pacs_instance['file_path']);
            $isDuplicate = (isset($upload['status']) && $upload['status'] === 'duplicate');

            // 2. Data penunjang
            $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->oneArray();

            $permintaan_radiologi = $this->db('permintaan_radiologi')
              ->where('no_rawat', $no_rawat)
              ->oneArray();

            $pasien = $this->db('reg_periksa')
              ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
              ->where('reg_periksa.no_rawat', $no_rawat)
              ->oneArray();

            $no_ktp_pasien = $pasien['no_ktp'] ?? '';

            // Ambil patient IHS ID
            $__patientResp = $this->getPatient($no_ktp_pasien);
            $__patientJson = json_decode($__patientResp);
            $id_pasien = '';
            if (
              is_object($__patientJson) &&
              isset($__patientJson->entry[0]->resource->id)
            ) {
              $id_pasien = $__patientJson->entry[0]->resource->id;
            }

            // 3. Kirim ImagingStudy ke FHIR
            $fhirResult = $client->sendImagingStudy([
              'patientId' => $id_pasien,
              'encounterId' => $mlite_satu_sehat_response['id_encounter'] ?? '',
              'serviceRequestId' => $mlite_satu_sehat_response['id_rad_request'] ?? '',
              'noRawat' => $no_rawat,
              'noOrder' => $permintaan_radiologi['noorder'] ?? '',
              'studyUID' => $pacs_study['study_instance_uid'] ?? '',
              'seriesUID' => $pacs_series['series_instance_uid'] ?? '',
              'instanceUID' => $pacs_instance['sop_instance_uid'] ?? '',
            ]);

            $fhirString = $fhirResult['response'];
            $fhirArr = json_decode($fhirString, true);
            $fhirPayloadArr = json_decode($fhirResult['payload'] ?? '{}', true);

            $response = json_encode([
              'status' => $isDuplicate ? 'duplicate' : 'success',
              'message' => $isDuplicate ? 'DICOM sudah ada di Satu Sehat (Duplicate).' : 'Berhasil kirim ke Satu Sehat',
              'dicom_raw' => $upload['raw'] ?? '',
              'fhir_payload' => $fhirPayloadArr ?: ($fhirResult['payload'] ?? ''),
              'fhir_raw' => $fhirArr ?: $fhirString,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            $id_imaging_study = isset_or(json_decode($response)->fhir_raw->id, '');

            $pesan = $isDuplicate
              ? 'DICOM sudah ada di Satu Sehat (Duplicate) — Mini PACS'
              : 'Sukses mengirim image ke Satu Sehat via Mini PACS!! — ID ImagingStudy: ' . $id_imaging_study;

            // 4. Simpan ID ImagingStudy ke database
            $this->db('mlite_satu_sehat_response')
              ->where('no_rawat', $no_rawat)
              ->save([
                'id_imaging_study' => $id_imaging_study
              ]);
                         

          } catch (\Exception $e) {
            $response = json_encode(['error' => $e->getMessage()], JSON_PRETTY_PRINT);
            $pesan = 'Gagal mengirim image ke Satu Sehat via Mini PACS: ' . $e->getMessage();
          }
        }

      } else {

        // Alur Orthanc (default)
        $accessionNumber = $this->getStudiIdByNoOrder($noorder);
        if (!$accessionNumber) {
          echo '<pre>' . json_encode(['error' => 'Tidak ada data image studi untuk accession number ' . $noorder, 'missing' => ['permintaan_radiologi.noorder' => 'missing']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . '</pre>';
          exit();
        }

        $orthanc_server = $this->settings->get('orthanc.server');
        // $orthanc_server = 'http://172.18.0.7:8042';
        $orthanc_user = $this->settings->get('orthanc.username');
        $orthanc_password = $this->settings->get('orthanc.password');

        $curl = curl_init();

        curl_setopt_array($curl, [
          CURLOPT_URL => $orthanc_server . '/modalities/DCMROUTER/store',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_TIMEOUT => 30,
          CURLOPT_CUSTOMREQUEST => 'POST',

          // Orthanc REST API butuh BASIC AUTH
          CURLOPT_USERPWD => $orthanc_user . ':' . $orthanc_password,

          // UUID instance Orthanc (plain text, BUKAN JSON)
          CURLOPT_POSTFIELDS => $accessionNumber,

          CURLOPT_HTTPHEADER => [
            'Content-Type: text/plain'
          ],
        ]);

        $response = curl_exec($curl);

        curl_close($curl);

      }
    }
    if ($render) {
      echo $this->draw('radiology.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getStudiIdByNoOrder($noorder)
  {

    $orthanc_server = $this->settings->get('orthanc.server');
    // $orthanc_server = 'http://172.18.0.7:8042';
    $orthanc_user = $this->settings->get('orthanc.username');
    $orthanc_password = $this->settings->get('orthanc.password');

    $ch = curl_init($orthanc_server . '/tools/find');

    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_USERPWD => $orthanc_user . ':' . $orthanc_password,
      CURLOPT_POST => true,
      CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
      CURLOPT_POSTFIELDS => json_encode([
        "Level" => "Study",
        "Query" => [
          "AccessionNumber" => $noorder
        ]
      ])
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $studyIds = json_decode($response, true);
    // print_r($studyIds);
    return $studyIds[0] ?? '';
  }

  public function getCarePlan($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->oneArray();

    $rtl = $pemeriksaan['rtl'] ?? null;

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
      $row['pemeriksaan'] = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat)
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();
      $rtl = $pemeriksaan['rtl'] ?? null;
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    if ($ihs_patient === '' || !$rtl || !$encounter_id) {
      $error = [
        'error' => 'Data tidak lengkap untuk CarePlan',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'rtl' => !$rtl ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('careplan.html', ['pesan' => 'Gagal mengirim careplan platform Satu Sehat!!', 'response' => htmlspecialchars_array($response)]);
      } else {
        echo $response;
      }
      exit();
    }

    $careplan = '{
        "resourceType" : "CarePlan", 
        "identifier" : {
            "system" : "http://sys-ids.kemkes.go.id/careplan/' . $this->organizationid . '", 
            "value" : "' . $no_rawat . '"
        }, 
        "title" : "Instruksi Medik dan Keperawatan Pasien", 
        "status" : "active", 
        "category" : [
            {
                "coding" : [
                    {
                        "system" : "http://snomed.info/sct", 
                        "code" : "736271009", 
                        "display" : "Outpatient care plan"
                    }
                ]
            }
        ], 
        "intent" : "plan", 
        "description" : "' . $rtl . '", 
        "subject" : {
            "reference" : "Patient/' . $ihs_patient . '", 
            "display" : "' . $nama_pasien . '"
        }, 
        "encounter" : {
            "reference": "Encounter/' . $encounter_id . '",
            "display": "' . $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi . '"
        }, 
        "created" : "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu . '", 
        "author" : {
            "reference" : "Practitioner/' . $id_dokter['practitioner_id'] . '", 
            "display" : "' . $nama_dokter . '"
        }
      }';

    // echo '<pre>'.$careplan.'</pre>';

    $curl = curl_init();

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/CarePlan',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $careplan,
    ));

    $response = curl_exec($curl);

    $decoded = json_decode($response);
    $id_careplan = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim careplan platform Satu Sehat!!';
    if ($id_careplan) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_careplan' => $id_careplan
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_careplan' => $id_careplan
          ]);
      }
      $pesan = 'Sukses mengirim careplan platform Satu Sehat!!';
    }

    curl_close($curl);

    if ($render) {
      echo $this->draw('careplan.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getAllergy($no_rawat, $render = true)
  {

    $zonawaktu = '+07:00';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '+08:00';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '+09:00';
    }


    $no_rawat = revertNoRawat($no_rawat);
    $kd_poli = $this->core->getRegPeriksaInfo('kd_poli', $no_rawat);
    $nm_poli = $this->core->getPoliklinikInfo('nm_poli', $kd_poli);
    $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
    $no_ktp_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
    $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
    $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
    $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
    $status_lanjut = $this->core->getRegPeriksaInfo('status_lanjut', $no_rawat);
    $tgl_registrasi = $this->core->getRegPeriksaInfo('tgl_registrasi', $no_rawat);
    $jam_reg = $this->core->getRegPeriksaInfo('jam_reg', $no_rawat);
    $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $no_rawat)->oneArray();
    $pemeriksaan = $this->db('pemeriksaan_ralan')->where('no_rawat', $no_rawat)->oneArray();

    $rtl = $pemeriksaan['rtl'] ?? null;

    $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();

    $id_dokter = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('practitioner_id')
      ->where('kd_dokter', $kd_dokter)
      ->oneArray();

    $kunjungan = 'Kunjungan';
    if ($status_lanjut == 'Ranap') {
      $kunjungan = 'Perawatan';
      $row['pemeriksaan'] = $this->db('pemeriksaan_ranap')
        ->where('no_rawat', $no_rawat)
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();
      $rtl = $pemeriksaan['rtl'] ?? null;
    }

    $__patientResp = $this->getPatient($no_ktp_pasien);
    $__patientJson = json_decode($__patientResp);
    $ihs_patient = '';
    if (is_object($__patientJson) && isset($__patientJson->entry) && is_array($__patientJson->entry) && isset($__patientJson->entry[0]) && isset($__patientJson->entry[0]->resource) && isset($__patientJson->entry[0]->resource->id)) {
      $ihs_patient = $__patientJson->entry[0]->resource->id;
    }

    $encounter_id = $mlite_satu_sehat_response['id_encounter'] ?? null;

    if ($ihs_patient === '' || !$encounter_id) {
      $error = [
        'error' => 'Data tidak lengkap untuk Allergy',
        'missing' => [
          'patient_id' => $ihs_patient === '' ? 'missing' : 'ok',
          'rtl' => !$rtl ? 'missing' : 'ok',
          'id_encounter' => !$encounter_id ? 'missing' : 'ok'
        ]
      ];
      $response = json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
      if ($render) {
        echo $this->draw('allergy.html', ['pesan' => 'Gagal mengirim allergy platform Satu Sehat!!', 'response' => htmlspecialchars_array($response)]);
      } else {
        echo $response;
      }
      exit();
    }

    $allergy_list = [
      [
        'deskripsi' => 'Allergy to food',
        'snomed_ct' => '414285001',
        'icd_10' => 'T78.1',
        'category' => 'food'
      ],
      [
        'deskripsi' => 'Allergy to drug',
        'snomed_ct' => '416098002',
        'icd_10' => 'T88.7',
        'category' => 'drug'
      ],
      [
        'deskripsi' => 'Allergy to nutraceutical',
        'snomed_ct' => '300910009',
        'icd_10' => 'J30.1',
        'category' => 'environment'
      ],
      [
        'deskripsi' => 'Allergy to dust',
        'snomed_ct' => '232350006',
        'icd_10' => 'J30.8',
        'category' => 'environment'
      ],
      [
        'deskripsi' => 'Allergic disposition',
        'snomed_ct' => '609328004',
        'icd_10' => 'T78.4',
        'category' => 'environment'
      ]
    ];

    $allergy_icd10 = array_column($allergy_list, 'icd_10');

    $row['allergy'] = [];

    $allergy = $this->db('diagnosa_pasien')
      ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
      ->where('no_rawat', $no_rawat)
      ->where('diagnosa_pasien.status', $status_lanjut)
      ->in('diagnosa_pasien.kd_penyakit', $allergy_icd10)
      ->oneArray();

    $allergy_map = array_column($allergy_list, null, 'icd_10');

    if (!empty($allergy) && isset($allergy_map[$allergy['kd_penyakit']])) {
      $row['allergy'] = $allergy_map[$allergy['kd_penyakit']];
    }

    $allergy = '{
        "resourceType" : "AllergyIntolerance", 
        "identifier" : {
            "system" : "http://sys-ids.kemkes.go.id/allergy/' . $this->organizationid . '", 
            "use" : "official",
            "value" : "' . $no_rawat . '"
        }, 
        "clinicalStatus": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/allergyintolerance-clinical",
                    "code": "active",
                    "display": "Active"
                }
            ]
        },
        "verificationStatus": {
            "coding": [
                {
                    "system": "http://terminology.hl7.org/CodeSystem/allergyintolerance-verification",
                    "code": "confirmed",
                    "display": "Confirmed"
                }
            ]
        },
        "category": [
            "food"
        ],
        "code": {
            "coding": [
                {
                    "system": "http://snomed.info/sct",
                    "code": "' . $row['allergy']['snomed_ct'] . '",
                    "display": "' . $row['allergy']['deskripsi'] . '"
                }
            ],
            "text": "' . $row['allergy']['deskripsi'] . '"
        },
        "patient": {
            "reference": "Patient/' . $ihs_patient . '",
            "display": "' . $nama_pasien . '"
        },
        "encounter": {
            "reference": "Encounter/' . $encounter_id . '",
            "display": "' . $kunjungan . ' ' . $nama_pasien . ' dari tanggal ' . $tgl_registrasi . '"
        },
        "recordedDate": "' . $pemeriksaan['tgl_perawatan'] . 'T' . $pemeriksaan['jam_rawat'] . $zonawaktu . '",
        "recorder": {
            "reference": "Practitioner/' . $id_dokter['practitioner_id'] . '",
            "display": "' . $nama_dokter . '"
        }
      }';

    $curl = curl_init();
    // echo '<pre>' . $allergy . '</pre>';

    curl_setopt_array($curl, array(
      CURLOPT_URL => $this->fhirurl . '/AllergyIntolerance',
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 0,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . json_decode($this->getToken())->access_token),
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => $allergy
    ));

    $response = curl_exec($curl);

    $decoded = json_decode($response);
    $id_allergy = (is_object($decoded) && isset($decoded->id)) ? $decoded->id : null;
    $pesan = 'Gagal mengirim allergy platform Satu Sehat!!';
    if ($id_allergy) {
      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
      if ($mlite_satu_sehat_response) {
        $this->db('mlite_satu_sehat_response')
          ->where('no_rawat', $no_rawat)
          ->save([
            'no_rawat' => $no_rawat,
            'id_allergy' => $id_allergy
          ]);
      } else {
        $this->db('mlite_satu_sehat_response')
          ->save([
            'no_rawat' => $no_rawat,
            'id_allergy' => $id_allergy
          ]);
      }
      $pesan = 'Sukses mengirim allergy platform Satu Sehat!!';
    }

    curl_close($curl);

    if ($render) {
      echo $this->draw('allergy.html', ['pesan' => htmlspecialchars_array($pesan), 'response' => htmlspecialchars_array($response)]);
    } else {
      echo $response;
    }
    exit();
  }

  public function getSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'satu_sehat', 'praktisi']));
    }
    return $this->draw('settings.html', ['satu_sehat' => htmlspecialchars_array($this->settings->get('satu_sehat')), 'mapping_lokasi' => htmlspecialchars_array($this->db('mlite_satu_sehat_lokasi')->toArray()), 'bidang' => htmlspecialchars_array($this->db('bidang')->toArray())]);
  }

  public function postSaveSettings()
  {
    if ($this->core->getUserInfo('role') != 'admin') {
        $this->notify('failure', 'Anda tidak memiliki hak akses untuk halaman ini.');
        redirect(url([ADMIN, 'satu_sehat', 'praktisi']));
    }
    foreach ($_POST['satu_sehat'] as $key => $val) {
      $this->settings('satu_sehat', $key, $val);
    }

    $this->notify('success', 'Pengaturan telah disimpan');
    redirect(url([ADMIN, 'satu_sehat', 'settings']));
  }

  public function anyPraktisi()
  {
    $response = [];
    if (isset($_POST['nik_dokter']) && $_POST['nik_dokter'] != '') {
      $response = json_decode($this->getPractitioner($_POST['nik_dokter']));
    }
    return $this->draw('praktisi.html', ['response' => htmlspecialchars_array(json_encode($response, JSON_PRETTY_PRINT))]);
  }

  public function anyPasien()
  {
    $response = [];
    if (isset($_POST['nik_pasien']) && $_POST['nik_pasien'] != '') {
      $response = json_decode($this->getPatient($_POST['nik_pasien']));
    }
    return $this->draw('pasien.html', ['response' => htmlspecialchars_array(json_encode($response, JSON_PRETTY_PRINT))]);
  }

  public function getDepartemen()
  {
    $poli = $this->db('poliklinik')->where('status', '1')->toArray();
    $mlite_satset = $this->db('mlite_satu_sehat_departemen')->toArray();
    $satu_sehat = [];
    foreach ($mlite_satset as $value) {
      $nama = $this->core->getDepartemenInfo($value['dep_id']);
      if ($nama == '') {
        $nama = $this->core->getPoliklinikInfo('nm_poli', $value['dep_id']);
      }
      $value['nama'] = $nama;
      $satu_sehat[] = $value;
    }
    return $this->draw('departemen.html', ['departemen' => htmlspecialchars_array($this->db('departemen')->toArray()), 'poli' => $poli, 'satu_sehat_departemen' => htmlspecialchars_array($satu_sehat)]);
  }

  public function getLokasi()
  {
    $poliklinik = $this->db('poliklinik')->select([
      'kode' => 'kd_poli',
      'nama' => 'nm_poli'
    ])->toArray();
    $bangsal = $this->db('bangsal')->select([
      'kode' => 'kd_bangsal',
      'nama' => 'nm_bangsal'
    ])->toArray();
    $lokasi = array_merge($poliklinik, $bangsal);
    return $this->draw('lokasi.html', [
      'lokasi' => htmlspecialchars_array($lokasi),
      'satu_sehat_departemen' => htmlspecialchars_array($this->db('mlite_satu_sehat_departemen')->join('departemen', 'departemen.dep_id=mlite_satu_sehat_departemen.dep_id')->toArray()),
      'satu_sehat_lokasi' => htmlspecialchars_array($this->db('mlite_satu_sehat_lokasi')
        ->join('mlite_satu_sehat_departemen', 'mlite_satu_sehat_departemen.id_organisasi_satusehat=mlite_satu_sehat_lokasi.id_organisasi_satusehat')
        ->join('departemen', 'departemen.dep_id=mlite_satu_sehat_departemen.dep_id')
        ->toArray())
    ]);
  }

  public function postSaveLokasi()
  {
    if (isset($_POST['simpan'])) {

      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $_POST['dep_id'])->oneArray();
      $id_organisasi_satusehat = $mlite_satu_sehat_departemen['id_organisasi_satusehat'];
      $id_lokasi_satusehat = json_decode($this->getLocation($_POST['kode'], $id_organisasi_satusehat))->id;

      if ($id_lokasi_satusehat != '') {
        $query = $this->db('mlite_satu_sehat_lokasi')->save(
          [
            'kode' => $_POST['kode'],
            'lokasi' => $_POST['lokasi'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat,
            'id_lokasi_satusehat' => $id_lokasi_satusehat,
            'longitude' => $this->settings->get('satu_sehat.longitude'),
            'latitude' => $this->settings->get('satu_sehat.latitude'),
            'altitude' => '0'
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping lokasi telah disimpan');
        } else {
          $this->notify('danger', 'Mapping lokasi gagal disimpan');
        }
      }
    }

    if (isset($_POST['update'])) {
      $mlite_satu_sehat_departemen = $this->db('mlite_satu_sehat_departemen')->where('dep_id', $_POST['dep_id'])->oneArray();
      $id_organisasi_satusehat = $mlite_satu_sehat_departemen['id_organisasi_satusehat'];

      $query = $this->db('mlite_satu_sehat_lokasi')
        ->where('id_lokasi_satusehat', $_POST['id_lokasi_satusehat'])
        ->save(
          [
            'kode' => $_POST['kode'],
            'lokasi' => $_POST['lokasi'],
            'id_organisasi_satusehat' => $id_organisasi_satusehat,
            'longitude' => $this->settings->get('satu_sehat.longitude'),
            'latitude' => $this->settings->get('satu_sehat.latitude'),
            'altitude' => '0'
          ]
        );
      if ($query) {
        $this->notify('success', 'Mapping lokasi telah disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_lokasi')
        ->where('id_lokasi_satusehat', $_POST['id_lokasi_satusehat'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping lokasi telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'lokasi']));
  }

  public function getMappingPraktisi()
  {
    $this->_addHeaderFiles();
    $apotek_setting = $this->settings->get('satu_sehat.praktisiapotek');
    $lab_setting = $this->settings->get('satu_sehat.praktisilab');
    $mapping_praktisi = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->join('dokter', 'dokter.kd_dokter=mlite_satu_sehat_mapping_praktisi.kd_dokter')
      ->toArray();
    $mapping_praktisi_apoteker = $this->db('mlite_satu_sehat_mapping_praktisi')
      ->select('pegawai.nama as nm_dokter, mlite_satu_sehat_mapping_praktisi.*')
      ->join('pegawai', 'pegawai.nik=mlite_satu_sehat_mapping_praktisi.kd_dokter')->toArray();

    $combined = array_merge($mapping_praktisi, $mapping_praktisi_apoteker);
    $unique = [];
    $seen = [];

    foreach ($combined as $item) {
      $key = $item['kd_dokter'];
      if (!isset($seen[$key])) {
        $seen[$key] = true;
        $unique[] = $item;
      }
    }

    $dokter = $this->db('dokter')->where('status', '1')->toArray();
    $apoteker = $this->db('pegawai')->where('stts_aktif', 'AKTIF')->where('bidang', $apotek_setting)->toArray();
    $lab = $this->db('pegawai')->where('stts_aktif', 'AKTIF')->where('bidang', $lab_setting)->toArray();
    $lab_apoteker = array_merge($lab, $apoteker);
    return $this->draw('mapping.praktisi.html', ['mapping_praktisi' => htmlspecialchars_array($unique), 'dokter' => htmlspecialchars_array($dokter), 'apoteker' => htmlspecialchars_array($lab_apoteker)]);
  }

  public function postSaveMappingPraktisi()
  {
    if (isset($_POST['simpan'])) {
      $kd_dokter = (is_null($_POST['dokter'])) ? $_POST['medis'] : $_POST['dokter'];
      $nik = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
      $bidang = $this->core->getPegawaiInfo('bidang', $kd_dokter);
      $send_json = json_decode($this->getPractitioner($nik))->entry[0]->resource->id;
      $apotek_setting = $this->settings->get('satu_sehat.praktisiapotek');
      $lab_setting = $this->settings->get('satu_sehat.praktisilab');
      $jenis_praktisi = 'Dokter';
      if ($bidang == $apotek_setting) {
        $jenis_praktisi = 'Apoteker';
      }
      if ($bidang == $lab_setting) {
        $jenis_praktisi = 'Laboratorium';
      }
      if ($send_json != '') {
        $query = $this->db('mlite_satu_sehat_mapping_praktisi')->save(
          [
            'practitioner_id' => $send_json,
            'kd_dokter' => $_POST['dokter'],
            'jenis_praktisi' => $jenis_praktisi,
          ]
        );
        if ($query) {
          $this->notify('success', 'Mapping praktisi telah disimpan ');
        } else {
          $this->notify('danger', 'Mapping depapraktisirtemen gagal disimpan');
        }
      }
    }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_praktisi')
        ->where('kd_dokter', $_POST['dokter'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping praktisi telah dihapus ');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingpraktisi']));
  }

  public function getCodeDrugForm($keyword)
  {
    $url = 'https://terminology.hl7.org/6.4.0/CodeSystem-v3-orderableDrugForm.json';

    // Get JSON data from the URL
    $json = file_get_contents($url);

    // Decode JSON to PHP array
    $data = json_decode($json, true);

    // Access values
    foreach ($data['concept'] as $value) {
      if ($value['display'] === $keyword) {
        return $value['code'];
      }
    }
  }

  public function searchObat($keyword)
  {

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products/all?page=1&size=5&product_type=farmasi&keyword=' . urlencode($keyword),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function searchIdentifierObat($keyword)
  {

    $url = $this->settings->get('satu_sehat.authurl');
    $parsed = parse_url($url);
    $baseUrl = $parsed['scheme'] . '://' . $parsed['host'];

    if ($this->getAccessToken() === '') {
      return ['error' => 'Gagal mendapatkan access token'];
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL => $baseUrl . '/kfa-v2/products?identifier=kfa&code=' . urlencode($keyword),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $this->getAccessToken(),
        'Accept: application/json'
      ]
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode($response, true);
  }

  public function getMappingObat()
  {
    $this->_addHeaderFiles();
    $databarang = $this->db('databarang')->where('status', '1')->toArray();
    $mapping_obat = $this->db('mlite_satu_sehat_mapping_obat')->toArray();
    return $this->draw('mapping.obat.html', ['databarang' => htmlspecialchars_array($databarang), 'mapping_obat_satu_sehat' => htmlspecialchars_array($mapping_obat)]);
  }

  public function getMappingObatSearch()
  {
    echo json_encode($this->searchObat($_GET['keyword']));
    exit();
  }

  public function regexZatAktif($string)
  {
    if (preg_match('/([\d\.]+)\s*([^\d\s]+)/', $string, $matches)) {
      return [
        'value' => $matches[1],
        'unit' => $matches[2],
      ];
    }

    return null;
  }

  public function postSaveObat()
  {
    if (isset($_POST['simpan'])) {

      $kfa = $this->db('mlite_kfa')->where('kode_kfa', $_POST['select_kfa'])->oneArray();
      if (!$kfa) {
        $this->notify('danger', 'Data KFA tidak ditemukan di master. Silakan import master KFA terlebih dahulu.');
        redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
      }

      // Isian manual (opsional) mengungguli nilai KFA; kode unit & rute
      // dinormalkan ke bentuk yang diterima validator SATUSEHAT.
      $this->_ermRalan(); // muat kelas service untuk normalisasi
      list($satuanDen, ) = \Plugins\Satu_Sehat\Services\SatuSehatResourceMappingService::normalizeSatuanDen(
        trim((string) ($_POST['satuan_den'] ?? '')) !== ''
          ? (string) $_POST['satuan_den']
          : (string) ($kfa['satuan_den'] ?? '')
      );
      list($kodeRoute, $namaRouteAuto, ) = \Plugins\Satu_Sehat\Services\SatuSehatResourceMappingService::normalizeKodeRoute((string) ($_POST['kode_route'] ?? ''));
      $namaRoute = trim((string) ($_POST['nama_route'] ?? ''));
      if ($namaRoute === '') {
        $namaRoute = $namaRouteAuto;
      }

      $query = $this->db('mlite_satu_sehat_mapping_obat')->save(
        [
          'kode_brng' => $_POST['kode_brng'],
          'kode_kfa' => $_POST['select_kfa'],
          'nama_kfa' => $kfa['nama_kfa'] ?? null,
          'kode_bahan' => $kfa['kode_bahan'] ?? null,
          'nama_bahan' => $kfa['nama_bahan'] ?? null,
          'numerator' => $kfa['numerator'] ?? null,
          'satuan_num' => $kfa['satuan_num'] ?? null,
          'denominator' => $kfa['denominator'] ?? null,
          'satuan_den' => $satuanDen !== '' ? $satuanDen : null,
          'nama_satuan_den' => trim((string) ($_POST['nama_satuan_den'] ?? '')) !== '' ? trim((string) $_POST['nama_satuan_den']) : ($kfa['nama_satuan_den'] ?? null),
          'kode_sediaan' => $kfa['kode_sediaan'] ?? null,
          'nama_sediaan' => $kfa['nama_sediaan'] ?? null,
          'kode_route' => $kodeRoute !== '' ? $kodeRoute : null,
          'nama_route' => $namaRoute !== '' ? $namaRoute : null,
          'type' => $_POST['type'],
        ]
      );
      if ($query) {
        $this->notify('success', 'Mapping obat telah disimpan');
      } else {
        $this->notify('danger', 'Mapping obat gagal disimpan');
      }
    }

    // if (isset($_POST['update'])) {
    //   $query = $this->db('mlite_satu_sehat_mapping_obat')
    //     ->where('kode_brng', $_POST['kode_brng'])
    //     ->save(
    //       [
    //         'obat_code' => $_POST['select_kfa'],
    //         'obat_system' => '',
    //         'obat_display' => $cari_obat['result']['name'],
    //         'type' => $_POST['type']  
    //       ]
    //     );
    //   if ($query) {
    //     $this->notify('success', 'Mapping obat telah disimpan');
    //   }
    // }

    if (isset($_POST['hapus'])) {
      $query = $this->db('mlite_satu_sehat_mapping_obat')
        ->where('kode_brng', $_POST['kode_brng'])
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping obat telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
  }

  /** Mapping tindakan (jns_perawatan) -> kode KPTL untuk Procedure/ServiceRequest. */
  public function getMappingTindakan()
  {
    $this->_ermRalan(); // memastikan tabel mapping tersedia
    $this->_addHeaderFiles();
    $tindakan = $this->db('jns_perawatan')->toArray();
    $mapping = $this->db('mlite_satu_sehat_mapping_tindakan')
      ->join('jns_perawatan', 'jns_perawatan.kd_jenis_prw = mlite_satu_sehat_mapping_tindakan.kd_jenis_prw')
      ->toArray();
    return $this->draw('mapping.tindakan.html', [
      'tindakan_satu_sehat' => htmlspecialchars_array($tindakan),
      'mapping_tindakan_satu_sehat' => htmlspecialchars_array($mapping),
    ]);
  }

  public function postSaveMappingTindakan()
  {
    $this->_ermRalan(); // memastikan tabel mapping tersedia
    if (isset($_POST['simpan'])) {
      $kd = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
      $kodeKtpl = trim((string) ($_POST['select_ktpl'] ?? ''));
      if ($kd === '' || $kodeKtpl === '') {
        $this->notify('danger', 'Tindakan dan kode KPTL wajib dipilih');
        redirect(url([ADMIN, 'satu_sehat', 'mappingtindakan']));
      }
      $ktpl = $this->db('mlite_ktpl')->where('kode_ktpl', $kodeKtpl)->oneArray();
      if (!$ktpl) {
        $this->notify('danger', 'Kode KPTL tidak ditemukan di codebook mlite_ktpl. Silakan impor master KPTL terlebih dahulu.');
        redirect(url([ADMIN, 'satu_sehat', 'mappingtindakan']));
      }
      $query = $this->db('mlite_satu_sehat_mapping_tindakan')->save([
        'kd_jenis_prw' => $kd,
        'kode_ktpl' => $kodeKtpl,
        'nama_ktpl' => trim((string) ($ktpl['nama_ktpl'] ?? '')),
      ]);
      if ($query) {
        $this->notify('success', 'Mapping tindakan telah disimpan');
      } else {
        $this->notify('danger', 'Mapping tindakan gagal disimpan');
      }
    }

    if (isset($_POST['hapus'])) {
      $kd = trim((string) ($_POST['kd_jenis_prw'] ?? ''));
      $query = $this->db('mlite_satu_sehat_mapping_tindakan')
        ->where('kd_jenis_prw', $kd)
        ->delete();
      if ($query) {
        $this->notify('success', 'Mapping tindakan telah dihapus');
      }
    }

    redirect(url([ADMIN, 'satu_sehat', 'mappingtindakan']));
  }

  /** Normalisasi isian satuan & rute mapping obat (bulk) agar Quantity lolos validasi. */
  public function postNormalisasiMappingObat()
  {
    $result = $this->_ermRalan()->mapping()->normalisasiMappingObat();
    $pesan = 'Normalisasi selesai: ' . (int) ($result['satuan'] ?? 0) . ' satuan dan ' . (int) ($result['route'] ?? 0) . ' rute diperbaiki.';
    $lewat = (array) ($result['lewat'] ?? []);
    if (!empty($lewat)) {
      $pesan .= ' Perlu isi manual (satuan belum dikenal): ' . implode(', ', array_slice($lewat, 0, 10)) . (count($lewat) > 10 ? ', ...' : '') . '.';
    }
    $this->notify(empty($lewat) ? 'success' : 'info', $pesan);
    redirect(url([ADMIN, 'satu_sehat', 'mappingobat']));
  }

  public function getBunban($periode = '')
  {
    $this->_addHeaderFiles();
    if ($periode == '') {
      $periode = date('Y-m-d');
    }
    if (isset($periode) && $periode != '') {
      $periode = $periode;
    }
    $data_response = [];
    $url = url([ADMIN, 'satu_sehat', 'bunban', $periode]);
    $mainMenu = url([ADMIN, 'satu_sehat', 'manage']);
    echo 'Tanggal Yang Dipilih : ' . $periode;
    echo '<br>
            <label for="tanggal">Pilih Tanggal:</label>
            <input type="date" id="tanggal" name="tanggal" required>
            <button type="button" onclick="redirectToDate()">Tampilkan</button>
      

          <script>
            function redirectToDate() {
            let currentLocation = window.location;
            console.log(currentLocation.origin + currentLocation.pathname);
            const params = new URLSearchParams(window.location.search);
             const t = params.get("t");
             console.log(t);
            var baseURL = currentLocation.origin + currentLocation.pathname;
              const dateValue = document.getElementById("tanggal").value;
              if (dateValue) {
                console.log("Redirecting to: " + baseURL + "/satu_sehat/bunban/" + dateValue + "?t=" + t);
                window.location.href = baseURL + "/" + dateValue + "?t=" + t;
              }
              return false;
            }
          </script>';
    echo '<br>';
    $cekbundle = $this->db('mlite_satu_sehat_log')->where('tgl_registrasi', $periode)->where('response', 'Belum')->limit(5)->toArray();
    if (!$cekbundle) {
      $limit = 5;
      $offset = 0;
      if (isset($_GET['offset']) && $_GET['offset'] != '') {
        $offset = $_GET['offset'];
      }
      $result = $this->db('reg_periksa')
        ->select('no_rawat')
        ->where('reg_periksa.tgl_registrasi', $periode)
        ->where('stts', '!=', 'Batal')
        ->where('kd_poli', '!=', 'IGD01')
        ->where('status_lanjut', 'Ralan')
        ->limit($limit)
        ->offset($offset)
        ->toArray();
      $no = 1;
      foreach ($result as $row) {
        $no_rawat = $row['no_rawat'];
        $cek_data = $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->oneArray();
        if (!$cek_data) {
          $this->db('mlite_satu_sehat_log')->save([
            'no_rawat' => $no_rawat,
            'tgl_registrasi' => $periode,
            'response' => 'Belum'
          ]);
          echo $no_rawat . "<br>";
          echo "Menyimpan data <br>";
          echo '==========================================<br>';
        } else {
          echo $no . "Sudah Ada<br>";
          echo '==========================================<br>';
        }
        $no++;
      }
      $offset += $limit;
      echo '<script type="text/javascript">
          document.addEventListener("DOMContentLoaded", function(event) { 
          let currentLocation = window.location;
          const params = new URLSearchParams(window.location.search);
          const t = params.get("t");
          let offset = null;
          let nextoffset = 5;
          if (!params.has("offset")) {
            nextoffset = offset + 5;
          } else {
            nextoffset = nextoffset + Number(params.get("offset"));
          }
          var baseURL = currentLocation.origin + currentLocation.pathname;
          const dateValue = document.getElementById("tanggal").value;
            var auto_refresh = setInterval(
              function ()
              {
                console.log(baseURL + "?offset="+ nextoffset +"&t=" + t);
                window.location.href = baseURL + "?offset="+ nextoffset +"&t=" + t;
              }, 30000); // refresh every 10000 milliseconds
          });
          </script>';
    } else {
      foreach ($cekbundle as $row) {
        $no_rawat = $row['no_rawat'];
        $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
        $row['response'] = null;
        if ($mlite_satu_sehat_response['id_encounter'] != '') {
          $row['response'] = $mlite_satu_sehat_response['id_encounter'];
          $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
            'response' => $mlite_satu_sehat_response['id_encounter']
          ]);
        } else {
          $row['response'] = $this->getEncounterBundle(convertNorawat($no_rawat), 'all');
          $response = json_decode(json_encode($row['response']), true);
          if ($response['issue'][0]['severity'] == 'error') {
            $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
              'response' => $response['issue'][0]['details']['text']
            ]);
          }
          ;
          if ($response['entry'][0]['response']['status'] == '201 Created') {
            $this->db('mlite_satu_sehat_log')->where('no_rawat', $no_rawat)->update([
              'response' => $response['entry'][0]['response']['resourceID']
            ]);
          }
        }
        $row['id_encounter'] = isset_or($mlite_satu_sehat_response['id_encounter'], '');
        $row['id_condition'] = isset_or($mlite_satu_sehat_response['id_condition'], '');
        $row['id_observation_ttvtensi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtensi'], '');
        $row['id_observation_ttvnadi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvnadi'], '');
        $row['id_observation_ttvrespirasi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvrespirasi'], '');
        $row['id_observation_ttvsuhu'] = isset_or($mlite_satu_sehat_response['id_observation_ttvsuhu'], '');
        $row['id_observation_ttvspo2'] = isset_or($mlite_satu_sehat_response['id_observation_ttvspo2'], '');
        $row['id_observation_ttvgcs'] = isset_or($mlite_satu_sehat_response['id_observation_ttvgcs'], '');
        $row['id_observation_ttvtinggi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtinggi'], '');
        $row['id_observation_ttvberat'] = isset_or($mlite_satu_sehat_response['id_observation_ttvberat'], '');
        $row['id_observation_ttvperut'] = isset_or($mlite_satu_sehat_response['id_observation_ttvperut'], '');
        $row['id_observation_ttvkesadaran'] = isset_or($mlite_satu_sehat_response['id_observation_ttvkesadaran'], '');
        $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
        $row['id_composition'] = isset_or($mlite_satu_sehat_response['id_composition'], '');
        $data_response[] = $row;
      }
      $json = json_encode($data_response);
      $return = json_decode($json, true);
      foreach ($return as $value) {
        echo '<br>';
        echo 'Encounter : ' . $value['id_encounter'] . '<br>';
        echo 'Condition : ' . $value['id_condition'] . '<br>';
        echo 'Procedure : ' . $value['id_procedure'] . '<br>';
        echo 'Nadi : ' . $value['id_observation_ttvnadi'] . '<br>';
        echo 'Respirasi : ' . $value['id_observation_ttvrespirasi'] . '<br>';
        echo 'Suhu : ' . $value['id_observation_ttvsuhu'] . '<br>';
        // echo 'Poli : '.$this->core->getPoliklinikInfo('nm_poli',$value['kd_poli']);
        echo '<br>';
        echo 'Nama Pasien : ' . $this->core->getPasienInfo('nm_pasien', $this->core->getRegPeriksaInfo('no_rkm_medis', $value['no_rawat']));
        echo '<br>';
        echo 'No Rawat : ' . $value['no_rawat'];
        echo '<br>';
        echo (json_encode($value['response']) == null) ? '' : json_encode($value['response']);
        echo '<br>';
        echo '==========================================';
      }
      echo '<br>';
      echo '<br>';
      echo '<script type="text/javascript">
      document.addEventListener("DOMContentLoaded", function(event) { 
        let currentLocation = window.location;
          const params = new URLSearchParams(window.location.search);
          var baseURL = currentLocation.origin + currentLocation.pathname;
          const dateValue = document.getElementById("tanggal").value;
          const t = params.get("t");
          let offset = null;
          let nextoffset = 5;
          let url = null
          if (!params.has("offset")) {
            nextoffset = offset + 5;
            url = baseURL + "?offset="+ nextoffset +"&t=" + t;
          } else {
            nextoffset = params.get("offset");
            url = baseURL + "?offset="+ nextoffset +"&t=" + t;
          }
          
        var auto_refresh = setInterval(
          function ()
          {
            console.log(url);
            window.location.href = url;
          }, 25000); // refresh every 10000 milliseconds
      });
      </script>';
    }
    echo '<a href="' . $mainMenu . '" class="btn btn-primary"> Menu Utama</a>';
    exit();
  }

  public function getResponse()
  {
    $this->_addHeaderFiles();
    return $this->draw('response.html');
  }

  public function postResponseApi()
  {
    $this->_addHeaderFiles();
    // Ambil rentang tanggal dari query string
    $start_date = isset($_GET['tanggal_awal']) && $_GET['tanggal_awal'] !== '' ? $_GET['tanggal_awal'] : date('Y-m-d');
    $end_date = isset($_GET['tanggal_akhir']) && $_GET['tanggal_akhir'] !== '' ? $_GET['tanggal_akhir'] : $start_date;

    // Validasi format YYYY-MM-DD
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
      $start_date = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
      $end_date = $start_date;
    }
    // Pastikan urutan start <= end
    if ($start_date > $end_date) {
      $tmp = $start_date;
      $start_date = $end_date;
      $end_date = $tmp;
    }

    $start = intval($_POST['start'] ?? 0);
    $length = intval($_POST['length'] ?? 10);
    $draw = intval($_POST['draw'] ?? 1); // untuk datatables tracking

    $searchTerm = $_POST['search']['value'] ?? '';

    $total = $this->db('reg_periksa')
      ->where('reg_periksa.tgl_registrasi', '>=', $start_date)
      ->where('reg_periksa.tgl_registrasi', '<=', $end_date)
      ->where('stts', '!=', 'Batal')
      ->count();

    $query = $this->db('reg_periksa')
      ->join('pasien', 'pasien.no_rkm_medis = reg_periksa.no_rkm_medis')
      ->join('dokter', 'dokter.kd_dokter = reg_periksa.kd_dokter')
      ->leftJoin('pegawai', 'pegawai.nik = reg_periksa.kd_dokter')
      ->where('reg_periksa.tgl_registrasi', '>=', $start_date)
      ->where('reg_periksa.tgl_registrasi', '<=', $end_date)
      ->where('stts', '!=', 'Batal');

    if ($searchTerm) {
      $query->where(function ($q) use ($searchTerm) {
        $q->where('reg_periksa.no_rawat', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.no_rkm_medis', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.tgl_registrasi', 'LIKE', "%$searchTerm%")
          ->orWhere('pasien.nm_pasien', 'LIKE', "%$searchTerm%")
          ->orWhere('pasien.no_ktp', 'LIKE', "%$searchTerm%")
          ->orWhere('dokter.nm_dokter', 'LIKE', "%$searchTerm%")
          ->orWhere('reg_periksa.kd_dokter', 'LIKE', "%$searchTerm%")
          ->orWhere('pegawai.no_ktp', 'LIKE', "%$searchTerm%");
      });
    }

    $filteredTotal = $query->count();

    $query_data = $query->select(['reg_periksa.*', 'nm_pasien' => 'pasien.nm_pasien', 'no_ktp_pasien' => 'pasien.no_ktp', 'nm_dokter' => 'dokter.nm_dokter', 'no_ktp_dokter' => 'pegawai.no_ktp'])
      ->limit($length)
      ->offset($start)
      ->toArray();

    $data_response = [];
    foreach ($query_data as $row) {

      $mlite_satu_sehat_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $row['no_rawat'])->oneArray();
      $row['no_rawat_converted'] = convertNoRawat($row['no_rawat']);
      $row['nm_poli'] = $this->core->getPoliklinikInfo('nm_poli', $row['kd_poli']);

      $praktisi_id = $this->db('mlite_satu_sehat_mapping_praktisi')->where('kd_dokter', $row['kd_dokter'])->oneArray();
      $row['praktisi_id'] = (is_array($praktisi_id) && isset($praktisi_id['practitioner_id'])) ? $praktisi_id['practitioner_id'] : '';

      $mlite_billing = $this->db('mlite_billing')->where('no_rawat', $row['no_rawat'])->oneArray();

      $pemeriksaan_ralan = $this->db('pemeriksaan_ralan')->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['tgl_pulang'] = isset_or($mlite_billing['tgl_billing'], isset_or($pemeriksaan_ralan['tgl_perawatan'], ''));

      if ($row['status_lanjut'] == 'Ranap') {
        $row['kd_kamar'] = $this->core->getKamarInapInfo('kd_kamar', $row['no_rawat']);
        $row['kd_poli'] = $this->core->getKamarInfo('kd_bangsal', $row['kd_kamar']);
        $row['nm_poli'] = $this->core->getBangsalInfo('nm_bangsal', $row['kd_poli']);
      }

      $mlite_satu_sehat_lokasi = $this->db('mlite_satu_sehat_lokasi')->where('kode', $row['kd_poli'])->oneArray();
      $row['id_organisasi'] = isset_or($mlite_satu_sehat_lokasi['id_organisasi_satusehat'], '');
      $row['id_lokasi'] = isset_or($mlite_satu_sehat_lokasi['id_lokasi_satusehat'], '');

      $row['pemeriksaan'] = $this->db('pemeriksaan_ralan')
        ->where('no_rawat', $row['no_rawat'])
        ->limit(1)
        ->desc('tgl_perawatan')
        ->oneArray();

      if ($row['status_lanjut'] == 'Ranap') {
        $row['pemeriksaan'] = $this->db('pemeriksaan_ranap')
          ->where('no_rawat', $row['no_rawat'])
          ->limit(1)
          ->desc('tgl_perawatan')
          ->oneArray();
      }

      $row['diagnosa_pasien'] = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit=diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $row['no_rawat'])
        ->where('diagnosa_pasien.status', $row['status_lanjut'])
        ->where('prioritas', '1')
        ->oneArray();

      $row['prosedur_pasien'] = $this->db('prosedur_pasien')
        ->join('icd9', 'icd9.kode=prosedur_pasien.kode')
        ->where('no_rawat', $row['no_rawat'])
        ->where('prosedur_pasien.status', $row['status_lanjut'])
        ->where('prioritas', '1')
        ->oneArray();

      $row['adime_gizi'] = $this->db('catatan_adime_gizi')
        ->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['immunization'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
        ->join('mlite_satu_sehat_mapping_obat', 'mlite_satu_sehat_mapping_obat.kode_brng=resep_dokter.kode_brng')
        ->where('mlite_satu_sehat_mapping_obat.type', 'vaksin')
        ->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['clinical_impression'] = isset_or($row['pemeriksaan']['penilaian'], '');

      $row['medications'] = $this->db('resep_obat')
        ->join('resep_dokter', 'resep_dokter.no_resep=resep_obat.no_resep')
        ->where('no_rawat', $row['no_rawat'])->oneArray();

      $row['medication_request'] = isset_or($row['medications']['tgl_peresepan'], '');

      $row['medication_dispense'] = isset_or($row['medications']['tgl_perawatan'], '');

      $row['medication_statement'] = isset_or($row['medications']['tgl_penyerahan'], '');

      $row['permintaan_radiologi'] = $this->db('permintaan_radiologi')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();

      $row['service_request_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_permintaan'], '');

      $row['specimen_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_sampel'], '');

      $row['observation_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_hasil'], '');

      $row['diagnostic_report_radiologi'] = isset_or($row['permintaan_radiologi']['tgl_hasil'], '');

      $pacs_study = $this->db('mlite_mini_pacs_study')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();
      $row['imaging_study_radiologi'] = isset($pacs_study['id']) ? $pacs_study['id'] : null;

      $row['permintaan_lab'] = $this->db('permintaan_lab')
        ->where('no_rawat', $row['no_rawat'])
        ->oneArray();

      $row['service_request_lab_pk'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['service_request_lab_pa'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['service_request_lab_mb'] = isset_or($row['permintaan_lab']['tgl_permintaan'], '');

      $row['specimen_lab_pk'] = isset_or($row['permintaan_lab']['tgl_sampel'], '');

      $row['specimen_lab_pa'] = $row['permintaan_lab'];

      $row['specimen_lab_mb'] = $row['permintaan_lab'];

      $row['observation_lab_pk'] = isset_or($row['permintaan_lab']['tgl_hasil'], '');

      $row['observation_lab_pa'] = $row['permintaan_lab'];

      $row['observation_lab_mb'] = $row['permintaan_lab'];

      $row['diagnostic_report_lab_pk'] = isset_or($row['permintaan_lab']['tgl_hasil'], '');

      $row['diagnostic_report_lab_pa'] = $row['permintaan_lab'];

      $row['diagnostic_report_lab_mb'] = $row['permintaan_lab'];

      $row['care_plan'] = isset_or($row['pemeriksaan']['rtl'], '');

      $allergy_list = [
        [
          'deskripsi' => 'Allergy to food',
          'snomed_ct' => '414285001',
          'icd_10' => 'T78.1',
          'category' => 'food'
        ],
        [
          'deskripsi' => 'Allergy to drug',
          'snomed_ct' => '416098002',
          'icd_10' => 'T88.7',
          'category' => 'drug'
        ],
        [
          'deskripsi' => 'Allergy to nutraceutical',
          'snomed_ct' => '300910009',
          'icd_10' => 'J30.1',
          'category' => 'environment'
        ],
        [
          'deskripsi' => 'Allergy to dust',
          'snomed_ct' => '232350006',
          'icd_10' => 'J30.8',
          'category' => 'environment'
        ],
        [
          'deskripsi' => 'Allergic disposition',
          'snomed_ct' => '609328004',
          'icd_10' => 'T78.4',
          'category' => 'environment'
        ]
      ];

      $allergy_icd10 = array_column($allergy_list, 'icd_10');

      $row['allergy'] = [];

      $allergy = $this->db('diagnosa_pasien')
        ->join('penyakit', 'penyakit.kd_penyakit = diagnosa_pasien.kd_penyakit')
        ->where('no_rawat', $row['no_rawat'])
        ->where('diagnosa_pasien.status', $row['status_lanjut'])
        ->in('diagnosa_pasien.kd_penyakit', $allergy_icd10)
        ->oneArray();

      $allergy_map = array_column($allergy_list, null, 'icd_10');

      if (!empty($allergy) && isset($allergy_map[$allergy['kd_penyakit']])) {
        $row['allergy'][] = $allergy_map[$allergy['kd_penyakit']];
      }

      $row['questionnaire'] = $this->db('catatan_perawatan')->where('no_rawat', $row['no_rawat'])->where('catatan', 'KPS')->oneArray();

      $row['id_encounter'] = isset_or($mlite_satu_sehat_response['id_encounter'], '');
      $row['id_condition'] = isset_or($mlite_satu_sehat_response['id_condition'], '');
      $row['id_clinical_impression'] = isset_or($mlite_satu_sehat_response['id_clinical_impression'], '');
      $row['id_observation_ttvtensi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtensi'], '');
      $row['id_observation_ttvnadi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvnadi'], '');
      $row['id_observation_ttvrespirasi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvrespirasi'], '');
      $row['id_observation_ttvsuhu'] = isset_or($mlite_satu_sehat_response['id_observation_ttvsuhu'], '');
      $row['id_observation_ttvspo2'] = isset_or($mlite_satu_sehat_response['id_observation_ttvspo2'], '');
      $row['id_observation_ttvgcs'] = isset_or($mlite_satu_sehat_response['id_observation_ttvgcs'], '');
      $row['id_observation_ttvtinggi'] = isset_or($mlite_satu_sehat_response['id_observation_ttvtinggi'], '');
      $row['id_observation_ttvberat'] = isset_or($mlite_satu_sehat_response['id_observation_ttvberat'], '');
      $row['id_observation_ttvperut'] = isset_or($mlite_satu_sehat_response['id_observation_ttvperut'], '');
      $row['id_observation_ttvkesadaran'] = isset_or($mlite_satu_sehat_response['id_observation_ttvkesadaran'], '');
      $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
      $row['id_composition'] = isset_or($mlite_satu_sehat_response['id_composition'], '');
      $row['id_medication_for_request'] = isset_or($mlite_satu_sehat_response['id_medication_for_request'], '');
      $row['id_medication_request'] = isset_or($mlite_satu_sehat_response['id_medication_request'], '');
      $row['id_medication_for_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_for_dispense'], '');
      $row['id_medication_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_dispense'], '');
      $row['id_immunization'] = isset_or($mlite_satu_sehat_response['id_immunization'], '');
      $row['id_procedure'] = isset_or($mlite_satu_sehat_response['id_procedure'], '');
      $row['id_clinical_impression'] = isset_or($mlite_satu_sehat_response['id_clinical_impression'], '');
      $row['id_medication_request'] = isset_or($mlite_satu_sehat_response['id_medication_request'], '');
      $row['id_medication_dispense'] = isset_or($mlite_satu_sehat_response['id_medication_dispense'], '');
      $row['id_medication_statement'] = isset_or($mlite_satu_sehat_response['id_medication_statement'], '');
      $row['id_rad_request'] = isset_or($mlite_satu_sehat_response['id_rad_request'], '');
      $row['id_rad_specimen'] = isset_or($mlite_satu_sehat_response['id_rad_specimen'], '');
      $row['id_rad_observation'] = isset_or($mlite_satu_sehat_response['id_rad_observation'], '');
      $row['id_rad_diagnostic'] = isset_or($mlite_satu_sehat_response['id_rad_diagnostic'], '');
      $row['id_imaging_study'] = isset_or($mlite_satu_sehat_response['id_imaging_study'], '');
      $row['id_lab_pk_request'] = isset_or($mlite_satu_sehat_response['id_lab_pk_request'], '');
      $row['id_service_request_lab_pa'] = isset_or($mlite_satu_sehat_response['id_service_request_lab_pa'], '');
      $row['id_service_request_lab_mb'] = isset_or($mlite_satu_sehat_response['id_service_request_lab_mb'], '');
      $row['id_lab_pk_specimen'] = isset_or($mlite_satu_sehat_response['id_lab_pk_specimen'], '');
      $row['id_specimen_lab_pa'] = isset_or($mlite_satu_sehat_response['id_specimen_lab_pa'], '');
      $row['id_specimen_lab_mb'] = isset_or($mlite_satu_sehat_response['id_specimen_lab_mb'], '');
      $row['id_lab_pk_observation'] = isset_or($mlite_satu_sehat_response['id_lab_pk_observation'], '');
      $row['id_observation_lab_pa'] = isset_or($mlite_satu_sehat_response['id_observation_lab_pa'], '');
      $row['id_observation_lab_mb'] = isset_or($mlite_satu_sehat_response['id_observation_lab_mb'], '');
      $row['id_lab_pk_diagnostic'] = isset_or($mlite_satu_sehat_response['id_lab_pk_diagnostic'], '');
      $row['id_diagnostic_report_lab_pa'] = isset_or($mlite_satu_sehat_response['id_diagnostic_report_lab_pa'], '');
      $row['id_diagnostic_report_lab_mb'] = isset_or($mlite_satu_sehat_response['id_diagnostic_report_lab_mb'], '');
      $row['id_careplan'] = isset_or($mlite_satu_sehat_response['id_careplan'], '');
      $row['id_allergy'] = isset_or($mlite_satu_sehat_response['id_allergy'], '');
      $row['id_questionnaire'] = isset_or($mlite_satu_sehat_response['id_questionnaire'], '');
      $data_response[] = $row;
    }
    // Format hasil
    echo json_encode([
      "draw" => $draw,
      "recordsFiltered" => $filteredTotal,
      "recordsTotal" => $total,
      "data" => $data_response
    ]);
    exit();
  }

  public function gen_uuid()
  {
    return sprintf(
      '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
      // 32 bits for "time_low"
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff),

      // 16 bits for "time_mid"
      mt_rand(0, 0xffff),

      // 16 bits for "time_hi_and_version",
      // four most significant bits holds version number 4
      mt_rand(0, 0x0fff) | 0x4000,

      // 16 bits, 8 bits for "clk_seq_hi_res",
      // 8 bits for "clk_seq_low",
      // two most significant bits holds zero and one for variant DCE1.1
      mt_rand(0, 0x3fff) | 0x8000,

      // 48 bits for "node"
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff),
      mt_rand(0, 0xffff)
    );
  }

  public function ran_char()
  {
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $randomChars = '';

    for ($i = 0; $i < 3; $i++) {
      $randomChars .= $characters[random_int(0, strlen($characters) - 1)];
    }
    return $randomChars;
  }

  public function convertTimeSatset($waktu)
  {
    $zonawaktu = '-7 hours';
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WITA') {
      $zonawaktu = '-8 hours';
    }
    if ($this->settings->get('satu_sehat.zonawaktu') == 'WIT') {
      $zonawaktu = '-9 hours';
    }
    $DateTime = new \DateTime($waktu);
    $DateTime->modify($zonawaktu);
    return $DateTime->format("Y-m-d\TH:i:s");
  }

  public function getKyc()
  {

    $this->authurl = $this->settings->get('satu_sehat.authurl');
    $this->fhirurl = $this->settings->get('satu_sehat.fhirurl');
    $this->clientid = $this->settings->get('satu_sehat.clientid');
    $this->secretkey = $this->settings->get('satu_sehat.secretkey');
    $this->organizationid = $this->settings->get('satu_sehat.organizationid');

    $client_id = $this->clientid;
    $client_secret = $this->secretkey;
    $auth_url = $this->authurl;
    $api_url = 'https://api-satusehat.kemkes.go.id/kyc/v1/generate-url';
    $environment = 'production';

    // nama petugas/operator Fasilitas Pelayanan Kesehatan (Fasyankes) yang akan melakukan validasi
    $agent_name = $this->core->getUserInfo('fullname', null, true);

    // NIK petugas/operator Fasilitas Pelayanan Kesehatan (Fasyankes) yang akan melakukan validasi
    $agent_nik = $this->core->getPegawaiInfo('no_ktp', $this->core->getUserInfo('username', null, true));

    // auth to satusehat
    $auth_result = $this->authenticateWithOAuth2($client_id, $client_secret, $auth_url);

    // Validate authentication result
    if ($auth_result === null) {
      error_log('Satu Sehat authentication failed: Invalid client credentials or auth URL');
      return $this->draw('error.html', [
        'title' => 'Authentication Error',
        'message' => 'Failed to authenticate with Satu Sehat API. Please check your client credentials and try again.'
      ]);
    }

    // Log successful authentication
    error_log('Satu Sehat authentication successful');

    // Example usage
    try {
      $kyc = new Kyc;
      $json = $kyc->generateUrl($agent_name, $agent_nik, $auth_result, $api_url, $environment);

      $validation_web = json_decode($json, TRUE);

      if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('Satu Sehat KYC JSON Parse Error: ' . json_last_error_msg() . ' - Response: ' . $json);
        return $this->draw('error.html', [
          'title' => 'KYC Response Error',
          'message' => 'Failed to parse KYC response from Satu Sehat API. Please try again later.'
        ]);
      }

      if (!isset($validation_web["data"]["url"])) {
        error_log('Satu Sehat KYC Error: No URL in response - ' . $json);
        return $this->draw('error.html', [
          'title' => 'KYC URL Error',
          'message' => 'KYC URL not found in Satu Sehat API response. Please check your configuration.'
        ]);
      }

      $url = $validation_web["data"]["url"];
      error_log('Satu Sehat KYC URL generated successfully');

      return $this->draw('kyc.html', ['url' => htmlspecialchars_array($url)]);

    } catch (\Exception $e) {
      error_log('Satu Sehat KYC Exception: ' . $e->getMessage());
      return $this->draw('error.html', [
        'title' => 'KYC Generation Error',
        'message' => htmlspecialchars_array('An error occurred while generating KYC URL: ' . $e->getMessage())
      ]);
    }
  }

  public function authenticateWithOAuth2($clientId, $clientSecret, $tokenUrl)
  {
    $curl = curl_init();
    $params = [
      'grant_type' => 'client_credentials',
      'client_id' => $clientId,
      'client_secret' => $clientSecret
    ];

    curl_setopt_array($curl, array(
      CURLOPT_URL => "$tokenUrl/accesstoken?grant_type=client_credentials",
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_ENCODING => '',
      CURLOPT_MAXREDIRS => 10,
      CURLOPT_TIMEOUT => 30,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
      CURLOPT_CUSTOMREQUEST => 'POST',
      CURLOPT_POSTFIELDS => http_build_query($params),
      CURLOPT_HTTPHEADER => array(
        'Content-Type: application/x-www-form-urlencoded'
      ),
    ));

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);

    curl_close($curl);

    // Check for cURL errors
    if ($curlError) {
      error_log('Satu Sehat OAuth2 cURL Error: ' . $curlError);
      return null;
    }

    // Check HTTP status code
    if ($httpCode !== 200) {
      error_log('Satu Sehat OAuth2 HTTP Error: ' . $httpCode . ' - Response: ' . $response);
      return null;
    }

    // Parse the response body
    $data = json_decode($response, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
      error_log('Satu Sehat OAuth2 JSON Parse Error: ' . json_last_error_msg() . ' - Response: ' . $response);
      return null;
    }

    // Check if access token exists in response
    if (!isset($data['access_token'])) {
      error_log('Satu Sehat OAuth2 Error: No access token in response - ' . json_encode($data));
      return null;
    }

    // Log successful authentication (without exposing the token)
    error_log('Satu Sehat OAuth2 authentication successful');

    // Return the access token
    return $data['access_token'];
  }

  public function get($url)
  {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
  }

  public function postFHIR($url, $token, $data)
  {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
      "Content-Type: application/fhir+json",
      "Authorization: Bearer $token"
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
  }

  // ==================================================================
  // Sub modul ERM Rawat Jalan (services/ resources/ view/ js/ css/)
  // ==================================================================

  /**
   * Muat class sub modul ERM Rawat Jalan dan kembalikan service utamanya.
   */
  private function _ermRalan()
  {
    static $service = null;
    if ($service === null) {
      // Class Plugins\Satu_Sehat\* dimuat otomatis oleh Autoloader PSR-4 mLITE.
      $service = new \Plugins\Satu_Sehat\Services\SatuSehatErmRalanService($this->core);
    }
    return $service;
  }

  /**
   * Muat class sub modul ERM Rawat Inap dan kembalikan service utamanya.
   */
  private function _ermRanap()
  {
    static $service = null;
    if ($service === null) {
      $service = new \Plugins\Satu_Sehat\Services\SatuSehatErmRanapService($this->core);
    }
    return $service;
  }

  /**
   * Muat class sub modul ERM IGD dan kembalikan service utamanya.
   */
  private function _ermIgd()
  {
    static $service = null;
    if ($service === null) {
      $service = new \Plugins\Satu_Sehat\Services\SatuSehatErmIgdService($this->core);
    }
    return $service;
  }

  /** @param \Plugins\Satu_Sehat\Services\SatuSehatErmRalanService|null $service Service ERM (default rawat jalan). */
  private function _ermSync($service = null)
  {
    static $syncs = [];
    $service = $service !== null ? $service : $this->_ermRalan();
    $key = get_class($service);
    if (!isset($syncs[$key])) {
      $syncs[$key] = new \Plugins\Satu_Sehat\Services\SatuSehatSyncService($this->core, $service);
    }
    return $syncs[$key];
  }

  /**
   * Render view sub modul ERM (view/admin/erm.html, erm.bundle.html, erm.log.html, erm.mapping.html).
   *
   * @param string $base Slug route ('ermralan' / 'ermranap' / 'ermigd') untuk URL navigasi.
   * @param string $ermLabel Label sub modul (mis. "ERM Rawat Inap").
   * @param string $ermJenis Jenis layanan (mis. "Rawat Inap").
   */
  private function _ermDraw($view, array $variables = [], $base = 'ermralan', $ermLabel = 'ERM Rawat Jalan', $ermJenis = 'Rawat Jalan')
  {
    $variables += [
      'erm_label' => $ermLabel,
      'erm_jenis' => $ermJenis,
      'url_ermralan' => url([ADMIN, 'satu_sehat', $base]),
      'url_log' => url([ADMIN, 'satu_sehat', $base . 'log']),
      'url_mapping' => url([ADMIN, 'satu_sehat', $base . 'mapping']),
      'rme_consent_status' => '',
      'rme_consent_badge' => '',
      'rme_consent_url' => '',
      'rme_consent_time' => '',
      'rme_consent_message' => '',
    ];
    return $this->draw($view, $variables);
  }

  private function _ermAssets()
  {
    $this->core->addCSS(url('plugins/satu_sehat/css/erm_ralan.css'));
    $this->core->addJS(url('plugins/satu_sehat/js/erm_ralan.js'), 'footer');
  }

  private function _ermBadge($status)
  {
    $status = (string) $status;
    if ($status === 'terkirim') {
      return ['label label-success', 'TERKIRIM'];
    }
    if ($status === 'gagal') {
      return ['label label-danger', 'GAGAL'];
    }
    if ($status === 'invalid') {
      return ['label label-warning', 'INVALID'];
    }
    if ($status === 'chl') {
      return ['label label-info', 'CHL'];
    }
    if ($status === 'shl') {
      return ['label label-primary', 'SHL'];
    }
    if ($status === 'consent') {
      return ['label label-warning', 'CONSENT'];
    }
    return ['label label-default', 'BELUM TERKIRIM'];
  }

  private function _ermSummaryList(array $grouped)
  {
    $list = [];
    foreach ($grouped as $type => $ids) {
      $list[] = ['type' => (string) $type, 'jumlah' => count((array) $ids)];
    }
    usort($list, function ($a, $b) {
      return strcmp($a['type'], $b['type']);
    });
    return $list;
  }

  private function _ermPagination($baseUrl, $page, $totalPages, array $query = [])
  {
    $items = [];
    if ($totalPages <= 1) {
      return $items;
    }
    $separator = strpos($baseUrl, '?') !== false ? '&' : '?';
    $link = function ($target) use ($baseUrl, $separator, $query) {
      $query['page'] = $target;
      return $baseUrl . $separator . http_build_query($query);
    };
    $items[] = ['url' => $link(max(1, $page - 1)), 'label' => '«', 'active' => ''];
    $start = max(1, $page - 3);
    $end = min($totalPages, $start + 6);
    $start = max(1, $end - 6);
    for ($i = $start; $i <= $end; $i++) {
      $items[] = ['url' => $link($i), 'label' => (string) $i, 'active' => $i === $page ? 'active' : ''];
    }
    $items[] = ['url' => $link(min($totalPages, $page + 1)), 'label' => '»', 'active' => ''];
    return $items;
  }

  private function _ermPrettify($text)
  {
    $text = (string) $text;
    if ($text === '') {
      return '-';
    }
    $json = json_decode($text, true);
    if (is_array($json)) {
      $text = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  }

  private function _ermCounters()
  {
    $counters = $this->_ermRalan()->mapping()->counters();
    $labels = [
      'praktisi' => ['Mapping Praktisi', 'Dokter/apoteker/petugas yang sudah punya ID IHS Practitioner.'],
      'lokasi' => ['Mapping Lokasi', 'Poli/bangsal yang sudah punya ID Location SATUSEHAT.'],
      'obat' => ['Mapping Obat', 'Item obat yang sudah dipetakan ke kode KFA.'],
      'lab' => ['Mapping Laboratorium', 'Item pemeriksaan lab yang sudah dipetakan ke LOINC.'],
      'radiologi' => ['Mapping Radiologi', 'Item radiologi yang sudah dipetakan ke kode standar.'],
      'erm_terkirim' => ['Kunjungan ERM Terkirim', 'Kunjungan rawat jalan/inap yang Bundlenya sudah diterima SATUSEHAT.'],
    ];
    $rows = [];
    foreach ($labels as $key => $info) {
      $rows[] = [
        'label' => $info[0],
        'jumlah' => (int) ($counters[$key] ?? 0),
        'keterangan' => $info[1],
      ];
    }
    return $rows;
  }

  /** Daftar / detail ERM Rawat Jalan. */
  public function getErmralan($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRalan();

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan rawat jalan %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermralan']));
      }

      $pipeline = $service->buildResourceEntries($no_rawat);
      $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
      $validation = $validator->validate($pipeline['entries']);

      $sections = $service->getErmSections($no_rawat);
      $identitas = $sections['identitas_pasien']['rows'];
      unset($sections['identitas_pasien']);

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $noRawatEnc = convertNorawat($no_rawat);

      // Status consent RME Nasional pasien (dari log CHL/SHL/consent terakhir).
      $rmeLog = \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService::lastRmeLog($this->core, $no_rawat);
      $rmeConsentStatus = is_array($rmeLog) ? (string) $rmeLog['status'] : '';
      $rmeConsentUrl = \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService::lastConsentUrl($this->core, $no_rawat);
      $rmeConsentBadge = '';
      if ($rmeConsentStatus !== '') {
        list($rmeConsentBadge) = $this->_ermBadge($rmeConsentStatus);
      }

      return $this->_ermDraw('erm.html', [
        'detail' => 'ya',
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'badge_html' => '<span class="' . $badgeClass . '">' . $badgeText . '</span>',
        'identitas' => $identitas,
        'sections' => array_values($sections),
        'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType($pipeline['entries'])),
        'validation_errors' => $validation['errors'],
        'validation_warnings' => $validation['warnings'],
        'rme_consent_status' => $rmeConsentStatus,
        'rme_consent_badge' => $rmeConsentBadge,
        'rme_consent_url' => $rmeConsentUrl,
        'rme_consent_time' => is_array($rmeLog) ? (string) ($rmeLog['created_at'] ?? '') : '',
        'rme_consent_message' => is_array($rmeLog) ? (string) ($rmeLog['message'] ?? '') : '',
        'url_sync' => url([ADMIN, 'satu_sehat', 'ermralansync']),
        'url_bundle' => url([ADMIN, 'satu_sehat', 'ermralanbundle', $noRawatEnc]),
        'url_mapping' => url([ADMIN, 'satu_sehat', 'ermralanmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermralan']),
      ]);
    }

    $tgl_awal = isset($_GET['tgl_awal']) ? (string) $_GET['tgl_awal'] : date('Y-m-01');
    $tgl_akhir = isset($_GET['tgl_akhir']) ? (string) $_GET['tgl_akhir'] : date('Y-m-d');
    $cari = trim((string) ($_GET['cari'] ?? ''));
    $filter_status = trim((string) ($_GET['status_kirim'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $filters = [
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'status_kirim' => $filter_status,
    ];
    $total = $service->countVisits($filters);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $rows = $service->getVisitList($filters, $perPage, ($page - 1) * $perPage);

    foreach ($rows as $i => $row) {
      $enc = convertNorawat((string) ($row['no_rawat'] ?? ''));
      list($badgeClass, $badgeText) = $this->_ermBadge($row['status_kirim'] ?? '');
      $rows[$i]['badge_class'] = $badgeClass;
      $rows[$i]['badge_text'] = $badgeText;
      $rows[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermralan', $enc]);
      $rows[$i]['url_bundle'] = url([ADMIN, 'satu_sehat', 'ermralanbundle', $enc]);
      $rows[$i]['url_mapping'] = url([ADMIN, 'satu_sehat', 'ermralanmapping', $enc]);
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d kunjungan', $start, $end, $total)
      : 'Tidak ada kunjungan';

    return $this->_ermDraw('erm.html', [
      'detail' => '',
      'rows' => $rows,
      'rows_count' => count($rows),
      'showing' => $showing,
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'filter_status' => $filter_status,
      'sel_all' => $filter_status === '' ? 'selected' : '',
      'sel_belum' => $filter_status === 'belum' ? 'selected' : '',
      'sel_terkirim' => $filter_status === 'terkirim' ? 'selected' : '',
      'sel_gagal' => $filter_status === 'gagal' ? 'selected' : '',
      'sel_invalid' => $filter_status === 'invalid' ? 'selected' : '',
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermralan']), $page, $totalPages, [
        'tgl_awal' => $tgl_awal,
        'tgl_akhir' => $tgl_akhir,
        'cari' => $cari,
        'status_kirim' => $filter_status,
      ]),
    ]);
  }

  /** Pratinjau Bundle transaction ERM Rawat Jalan. */
  public function getErmralanbundle($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRalan();
    if ($no_rawat === null || $no_rawat === '') {
      return $this->_ermDraw('erm.bundle.html', ['no_rawat' => '', 'erm_label' => 'ERM Rawat Jalan']);
    }

    $no_rawat = $service->normalizeNoRawat($no_rawat);
    $emr = $service->getEmr($no_rawat);
    if (empty($emr['reg_periksa'])) {
      $this->notify('failure', 'Kunjungan rawat jalan %s tidak ditemukan.', $no_rawat);
      redirect(url([ADMIN, 'satu_sehat', 'ermralan']));
    }

    $bundle = $service->buildTransactionBundle($no_rawat);
    $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
    $validation = $validator->validate(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []);
    $bundleJson = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return $this->_ermDraw('erm.bundle.html', [
      'no_rawat' => $no_rawat,
      'no_rawat_enc' => convertNorawat($no_rawat),
      'erm_label' => 'ERM Rawat Jalan',
      'bundle_json' => htmlspecialchars((string) $bundleJson, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
      'jumlah_entry' => count(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []),
      'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : [])),
      'validation_errors' => $validation['errors'],
      'validation_warnings' => $validation['warnings'],
      'url_sync' => url([ADMIN, 'satu_sehat', 'ermralansync']),
      'url_back' => url([ADMIN, 'satu_sehat', 'ermralan', convertNorawat($no_rawat)]),
    ]);
  }

  /** Log sinkronisasi ERM Rawat Jalan (semua kunjungan / per no_rawat). */
  public function getErmralanlog($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRalan();
    $filter = ($no_rawat !== null && $no_rawat !== '') ? $service->normalizeNoRawat($no_rawat) : null;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $sync = $this->_ermSync();
    $total = $sync->countLogs($filter);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $logs = $sync->getLogs($filter, $perPage, ($page - 1) * $perPage);

    foreach ($logs as $i => $row) {
      list($badgeClass) = $this->_ermBadge($row['status'] ?? '');
      $logs[$i]['badge_class'] = $badgeClass;
      $logs[$i]['status_text'] = strtoupper((string) ($row['status'] ?? ''));
      $logs[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermralan', convertNorawat((string) ($row['no_rawat'] ?? ''))]);
      $logs[$i]['request'] = $this->_ermPrettify((string) ($row['request'] ?? ''));
      $logs[$i]['response'] = $this->_ermPrettify((string) ($row['response'] ?? ''));
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d log', $start, $end, $total)
      : 'Belum ada log';

    return $this->_ermDraw('erm.log.html', [
      'logs' => $logs,
      'logs_count' => count($logs),
      'no_rawat' => (string) ($filter ?? ''),
      'showing' => $showing,
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermralanlog']), $page, $totalPages, [
        'no_rawat' => (string) ($filter ?? ''),
      ]),
    ]);
  }

  /** Mapping resource SATUSEHAT per kunjungan + kesiapan mapping master. */
  public function getErmralanmapping($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRalan();
    $vars = [
      'no_rawat' => '',
      'counters' => $this->_ermCounters(),
    ];

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan rawat jalan %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermralan']));
      }

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      $sections = $service->getErmSections($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $resourceMap = json_decode((string) ($visitMapping['resource_map'] ?? ''), true);
      $noRawatEnc = convertNorawat($no_rawat);

      $vars = array_merge($vars, [
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'identitas' => $sections['identitas_pasien']['rows'],
        'badge_class' => $badgeClass,
        'status_text' => $badgeText,
        'patient_id' => (string) ($visitMapping['patient_id'] ?? ($emr['mapping']['patient_id'] ?? '')),
        'encounter_id' => (string) ($visitMapping['encounter_id'] ?? ''),
        'practitioner_id' => (string) ($visitMapping['practitioner_id'] ?? ($emr['mapping']['practitioner_id'] ?? '')),
        'location_id' => (string) ($visitMapping['location_id'] ?? ($emr['mapping']['location_id'] ?? '')),
        'organization_id' => (string) ($visitMapping['organization_id'] ?? ($emr['mapping']['organization_id'] ?? '')),
        'has_resource_map' => is_array($resourceMap) && !empty($resourceMap),
        'resource_map_json' => is_array($resourceMap)
          ? htmlspecialchars(json_encode($resourceMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_HTML5, 'UTF-8')
          : '',
        'url_save' => url([ADMIN, 'satu_sehat', 'ermralanmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermralan', $noRawatEnc]),
      ]);
    }

    return $this->_ermDraw('erm.mapping.html', $vars);
  }

  /** Sinkronisasi (ajax): kirim Bundle transaction ERM ke SATUSEHAT. */
  public function postErmralansync($no_rawat = null)
  {
    header('Content-Type: application/json; charset=utf-8');
    $service = $this->_ermRalan();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      http_response_code(422);
      echo json_encode(['status' => 'error', 'message' => 'No. rawat wajib diisi.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $result = $this->_ermSync()->sync($no_rawat);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  /**
   * RME Nasional (ajax): kembalikan URL RME Nasional SATUSEHAT untuk sebuah
   * kunjungan (rawat jalan / IGD / rawat inap). Alur: token -> SHL; bila
   * consent belum ada, buat CHL (bypass EMERGENCY hanya untuk pasien IGD /
   * fallback aktif) lalu coba buka RME sekali lagi.
   */
  public function postSatusehatrme($no_rawat = null)
  {
    header('Content-Type: application/json; charset=utf-8');
    $jenis = trim((string) ($_POST['jenis'] ?? 'ralan'));
    if (!in_array($jenis, ['ralan', 'igd', 'ranap'], true)) {
      $jenis = 'ralan';
    }
    $service = $jenis === 'igd' ? $this->_ermIgd() : ($jenis === 'ranap' ? $this->_ermRanap() : $this->_ermRalan());
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      http_response_code(422);
      echo json_encode(['status' => 'error', 'message' => 'No. rawat wajib diisi.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $emr = $service->getEmr($no_rawat);
    if (empty($emr['reg_periksa'])) {
      http_response_code(404);
      echo json_encode(['status' => 'error', 'message' => 'Kunjungan ' . $no_rawat . ' tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    // ID IHS pasien: dari mapping kunjungan, bila kosong lakukan lookup via NIK.
    $patientId = (string) ($emr['mapping']['patient_id'] ?? '');
    if ($patientId === '') {
      $patientId = $service->mapping()->patientId($emr, true);
    }
    $practitionerId = (string) ($emr['mapping']['practitioner_id'] ?? '');
    $organizationId = (string) ($emr['mapping']['organization_id'] ?? '');

    $missing = [];
    if ($patientId === '') {
      $missing[] = 'ID IHS pasien (mapping pasien / NIK tidak ditemukan)';
    }
    if ($practitionerId === '') {
      $missing[] = 'ID IHS praktisi (Mapping Praktisi)';
    }
    if ($organizationId === '') {
      $missing[] = 'ID Organization SATUSEHAT (pengaturan plugin)';
    }
    if ($missing) {
      http_response_code(422);
      echo json_encode(['status' => 'error', 'message' => 'Data belum lengkap: ' . implode(', ', $missing) . '.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $ctx = [
      'patient_id' => $patientId,
      'patient_name' => (string) ($emr['pasien']['nm_pasien'] ?? ''),
      'practitioner_id' => $practitionerId,
      'practitioner_name' => (string) ($emr['dokter']['nm_dokter'] ?? ''),
      'organization_id' => $organizationId,
      'organization_name' => (string) $this->settings->get('settings.nama_instansi'),
    ];

    $rme = new \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService($this->core, $no_rawat);
    $open = $rme->openRmeNasional($ctx);

    if ($open['status'] === 'success') {
      echo json_encode([
        'status' => 'success',
        'message' => $open['message'],
        'url' => (string) ($open['data']['url'] ?? ''),
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit;
    }

    if ($open['status'] === 'consent_required') {
      // Consent belum ada: buat Consent Health Link, dengan bypass EMERGENCY
      // hanya untuk pasien IGD (kd_poli sama dengan setting settings.igd),
      // lalu coba buka RME sekali lagi.
      $chlCtx = $ctx;
      $igdPoli = trim((string) $this->settings->get('settings.igd'));
      $kdPoli = trim((string) ($emr['reg_periksa']['kd_poli'] ?? ''));
      if ($igdPoli !== '' && $kdPoli === $igdPoli) {
        $chlCtx['type_medical_summary'] = 'EMERGENCY';
      }
      $chl = $rme->createConsentHealthLink($chlCtx);
      $consentUrl = (string) ($chl['data']['url'] ?? '');

      if ($chl['status'] === 'success' && $consentUrl !== '') {
        // Log khusus consent (link persetujuan dibuat).
        $rme->log(
          \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService::LOG_CONSENT,
          (int) ($chl['data']['http_code'] ?? 0),
          0,
          isset($chlCtx['type_medical_summary'])
            ? 'Consent verification link dibuat (bypass EMERGENCY).'
            : 'Consent verification link dibuat.',
          null,
          json_encode(['verificationUrl' => $consentUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
      }
      if ($chl['status'] !== 'success' && $consentUrl === '') {
        // Fallback: tampilkan link consent dari log sebelumnya bila pernah berhasil dibuat.
        $consentUrl = \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService::lastConsentUrl($this->core, $no_rawat);
      }

      // Fallback opsional (setting rme_emergency_fallback): bila CHL jalur normal
      // gagal di server ChaRME, coba sekali lagi dengan bypass EMERGENCY agar RME
      // tetap dapat dibuka. Default mati; aktifkan hanya bila fasyankes mengizinkan.
      if ($chl['status'] !== 'success'
        && trim((string) $this->settings->get('satu_sehat.rme_emergency_fallback')) !== '') {
        $chlFallback = $chlCtx;
        $chlFallback['type_medical_summary'] = 'EMERGENCY';
        $chlFallbackResp = $rme->createConsentHealthLink($chlFallback);
        $consentUrl = (string) ($chlFallbackResp['data']['url'] ?? '');
        if ($chlFallbackResp['status'] === 'success' && $consentUrl !== '') {
          $chl = $chlFallbackResp;
          $rme->log(
            \Plugins\Satu_Sehat\Services\SatuSehatRmeNasionalService::LOG_CONSENT,
            (int) ($chlFallbackResp['data']['http_code'] ?? 0),
            0,
            'Consent verification link dibuat via fallback EMERGENCY (CHL normal gagal).',
            null,
            json_encode(['verificationUrl' => $consentUrl], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
          );
        }
      }

      // Coba buka RME lagi setelah consent link tersedia.
      if ($chl['status'] === 'success') {
        $retry = $rme->openRmeNasional($ctx);
        if ($retry['status'] === 'success') {
          echo json_encode([
            'status' => 'success',
            'message' => $retry['message'],
            'url' => (string) ($retry['data']['url'] ?? ''),
            'consent_url' => $consentUrl,
          ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
          exit;
        }
      }

      $fallbackNote = ($chl['status'] !== 'success' && $consentUrl !== '')
        ? ' Menampilkan link persetujuan yang pernah dibuat sebelumnya.'
        : '';
      echo json_encode([
        'status' => 'consent_required',
        'message' => $chl['status'] === 'success'
          ? 'Link persetujuan (consent) dibuat. Buka link berikut untuk menyetujui akses RME pasien.'
          : ($chl['message'] . $fallbackNote),
        'consent_url' => $consentUrl,
      ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
      exit;
    }

    http_response_code(502);
    echo json_encode(['status' => 'error', 'message' => $open['message']], JSON_UNESCAPED_UNICODE);
    exit;
  }

  /** Simpan mapping resource SATUSEHAT per kunjungan. */
  public function postErmralanmapping($no_rawat = null)
  {
    $service = $this->_ermRalan();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      $this->notify('failure', 'No. rawat wajib diisi.');
      redirect(url([ADMIN, 'satu_sehat', 'ermralanmapping']));
    }

    $fields = [];
    foreach (['patient_id', 'encounter_id', 'practitioner_id', 'location_id', 'organization_id'] as $field) {
      $fields[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $service->mapping()->saveVisitMapping($no_rawat, $fields);
    $this->notify('success', 'Mapping resource SATUSEHAT untuk %s telah disimpan.', $no_rawat);
    redirect(url([ADMIN, 'satu_sehat', 'ermralanmapping', convertNorawat($no_rawat)]));
  }

  // ==================================================================
  // Sub modul ERM Rawat Inap (services/SatuSehatErmRanapService.php)
  // ==================================================================

  /** Daftar / detail ERM Rawat Inap. */
  public function getErmranap($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRanap();

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan rawat inap %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermranap']));
      }

      $pipeline = $service->buildResourceEntries($no_rawat);
      $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
      $validation = $validator->validate($pipeline['entries']);

      $sections = $service->getErmSections($no_rawat);
      $identitas = $sections['identitas_pasien']['rows'];
      unset($sections['identitas_pasien']);

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $noRawatEnc = convertNorawat($no_rawat);

      return $this->_ermDraw('erm.html', [
        'detail' => 'ya',
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'badge_html' => '<span class=\"' . $badgeClass . '\">' . $badgeText . '</span>',
        'identitas' => $identitas,
        'sections' => array_values($sections),
        'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType($pipeline['entries'])),
        'validation_errors' => $validation['errors'],
        'validation_warnings' => $validation['warnings'],
        'url_sync' => url([ADMIN, 'satu_sehat', 'ermranapsync']),
        'url_bundle' => url([ADMIN, 'satu_sehat', 'ermranapbundle', $noRawatEnc]),
        'url_mapping' => url([ADMIN, 'satu_sehat', 'ermranapmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermranap']),
      ], 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
    }

    $tgl_awal = isset($_GET['tgl_awal']) ? (string) $_GET['tgl_awal'] : date('Y-m-01');
    $tgl_akhir = isset($_GET['tgl_akhir']) ? (string) $_GET['tgl_akhir'] : date('Y-m-d');
    $cari = trim((string) ($_GET['cari'] ?? ''));
    $filter_status = trim((string) ($_GET['status_kirim'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $filters = [
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'status_kirim' => $filter_status,
    ];
    $total = $service->countVisits($filters);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $rows = $service->getVisitList($filters, $perPage, ($page - 1) * $perPage);

    foreach ($rows as $i => $row) {
      $enc = convertNorawat((string) ($row['no_rawat'] ?? ''));
      list($badgeClass, $badgeText) = $this->_ermBadge($row['status_kirim'] ?? '');
      $rows[$i]['badge_class'] = $badgeClass;
      $rows[$i]['badge_text'] = $badgeText;
      $rows[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermranap', $enc]);
      $rows[$i]['url_bundle'] = url([ADMIN, 'satu_sehat', 'ermranapbundle', $enc]);
      $rows[$i]['url_mapping'] = url([ADMIN, 'satu_sehat', 'ermranapmapping', $enc]);
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d kunjungan', $start, $end, $total)
      : 'Tidak ada kunjungan';

    return $this->_ermDraw('erm.html', [
      'detail' => '',
      'rows' => $rows,
      'rows_count' => count($rows),
      'showing' => $showing,
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'filter_status' => $filter_status,
      'sel_all' => $filter_status === '' ? 'selected' : '',
      'sel_belum' => $filter_status === 'belum' ? 'selected' : '',
      'sel_terkirim' => $filter_status === 'terkirim' ? 'selected' : '',
      'sel_gagal' => $filter_status === 'gagal' ? 'selected' : '',
      'sel_invalid' => $filter_status === 'invalid' ? 'selected' : '',
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermranap']), $page, $totalPages, [
        'tgl_awal' => $tgl_awal,
        'tgl_akhir' => $tgl_akhir,
        'cari' => $cari,
        'status_kirim' => $filter_status,
      ]),
    ], 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
  }

  /** Pratinjau Bundle transaction ERM Rawat Inap. */
  public function getErmranapbundle($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRanap();
    if ($no_rawat === null || $no_rawat === '') {
      return $this->_ermDraw('erm.bundle.html', ['no_rawat' => ''], 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
    }

    $no_rawat = $service->normalizeNoRawat($no_rawat);
    $emr = $service->getEmr($no_rawat);
    if (empty($emr['reg_periksa'])) {
      $this->notify('failure', 'Kunjungan rawat inap %s tidak ditemukan.', $no_rawat);
      redirect(url([ADMIN, 'satu_sehat', 'ermranap']));
    }

    $bundle = $service->buildTransactionBundle($no_rawat);
    $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
    $validation = $validator->validate(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []);
    $bundleJson = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return $this->_ermDraw('erm.bundle.html', [
      'no_rawat' => $no_rawat,
      'no_rawat_enc' => convertNorawat($no_rawat),
      'bundle_json' => htmlspecialchars((string) $bundleJson, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
      'jumlah_entry' => count(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []),
      'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : [])),
      'validation_errors' => $validation['errors'],
      'validation_warnings' => $validation['warnings'],
      'url_sync' => url([ADMIN, 'satu_sehat', 'ermranapsync']),
      'url_back' => url([ADMIN, 'satu_sehat', 'ermranap', convertNorawat($no_rawat)]),
    ], 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
  }

  /** Log sinkronisasi ERM Rawat Inap (semua kunjungan / per no_rawat). */
  public function getErmranaplog($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRanap();
    $filter = ($no_rawat !== null && $no_rawat !== '') ? $service->normalizeNoRawat($no_rawat) : null;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $sync = $this->_ermSync($service);
    $total = $sync->countLogs($filter);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $logs = $sync->getLogs($filter, $perPage, ($page - 1) * $perPage);

    foreach ($logs as $i => $row) {
      list($badgeClass) = $this->_ermBadge($row['status'] ?? '');
      $logs[$i]['badge_class'] = $badgeClass;
      $logs[$i]['status_text'] = strtoupper((string) ($row['status'] ?? ''));
      $logs[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermranap', convertNorawat((string) ($row['no_rawat'] ?? ''))]);
      $logs[$i]['request'] = $this->_ermPrettify((string) ($row['request'] ?? ''));
      $logs[$i]['response'] = $this->_ermPrettify((string) ($row['response'] ?? ''));
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d log', $start, $end, $total)
      : 'Belum ada log';

    return $this->_ermDraw('erm.log.html', [
      'logs' => $logs,
      'logs_count' => count($logs),
      'no_rawat' => (string) ($filter ?? ''),
      'showing' => $showing,
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermranaplog']), $page, $totalPages, [
        'no_rawat' => (string) ($filter ?? ''),
      ]),
    ], 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
  }

  /** Mapping resource SATUSEHAT per kunjungan rawat inap + kesiapan mapping master. */
  public function getErmranapmapping($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermRanap();
    $vars = [
      'no_rawat' => '',
      'counters' => $this->_ermCounters(),
    ];

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan rawat inap %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermranap']));
      }

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      $sections = $service->getErmSections($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $resourceMap = json_decode((string) ($visitMapping['resource_map'] ?? ''), true);
      $noRawatEnc = convertNorawat($no_rawat);

      $vars = array_merge($vars, [
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'identitas' => $sections['identitas_pasien']['rows'],
        'badge_class' => $badgeClass,
        'status_text' => $badgeText,
        'patient_id' => (string) ($visitMapping['patient_id'] ?? ($emr['mapping']['patient_id'] ?? '')),
        'encounter_id' => (string) ($visitMapping['encounter_id'] ?? ''),
        'practitioner_id' => (string) ($visitMapping['practitioner_id'] ?? ($emr['mapping']['practitioner_id'] ?? '')),
        'location_id' => (string) ($visitMapping['location_id'] ?? ($emr['mapping']['location_id'] ?? '')),
        'organization_id' => (string) ($visitMapping['organization_id'] ?? ($emr['mapping']['organization_id'] ?? '')),
        'has_resource_map' => is_array($resourceMap) && !empty($resourceMap),
        'resource_map_json' => is_array($resourceMap)
          ? htmlspecialchars(json_encode($resourceMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_HTML5, 'UTF-8')
          : '',
        'url_save' => url([ADMIN, 'satu_sehat', 'ermranapmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermranap', $noRawatEnc]),
      ]);
    }

    return $this->_ermDraw('erm.mapping.html', $vars, 'ermranap', 'ERM Rawat Inap', 'Rawat Inap');
  }

  /** Sinkronisasi (ajax): kirim Bundle transaction ERM Rawat Inap ke SATUSEHAT. */
  public function postErmranapsync($no_rawat = null)
  {
    header('Content-Type: application/json; charset=utf-8');
    $service = $this->_ermRanap();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      http_response_code(422);
      echo json_encode(['status' => 'error', 'message' => 'No. rawat wajib diisi.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $result = $this->_ermSync($service)->sync($no_rawat);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  /** Simpan mapping resource SATUSEHAT per kunjungan rawat inap. */
  public function postErmranapmapping($no_rawat = null)
  {
    $service = $this->_ermRanap();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      $this->notify('failure', 'No. rawat wajib diisi.');
      redirect(url([ADMIN, 'satu_sehat', 'ermranapmapping']));
    }

    $fields = [];
    foreach (['patient_id', 'encounter_id', 'practitioner_id', 'location_id', 'organization_id'] as $field) {
      $fields[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $service->mapping()->saveVisitMapping($no_rawat, $fields);
    $this->notify('success', 'Mapping resource SATUSEHAT untuk %s telah disimpan.', $no_rawat);
    redirect(url([ADMIN, 'satu_sehat', 'ermranapmapping', convertNorawat($no_rawat)]));
  }

  // ==================================================================
  // Sub modul ERM IGD (services/SatuSehatErmIgdService.php)
  // ==================================================================

  /** Daftar / detail ERM IGD. */
  public function getErmigd($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermIgd();

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan IGD %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermigd']));
      }

      $pipeline = $service->buildResourceEntries($no_rawat);
      $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
      $validation = $validator->validate($pipeline['entries']);

      $sections = $service->getErmSections($no_rawat);
      $identitas = $sections['identitas_pasien']['rows'];
      unset($sections['identitas_pasien']);

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $noRawatEnc = convertNorawat($no_rawat);

      return $this->_ermDraw('erm.html', [
        'detail' => 'ya',
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'badge_html' => '<span class="' . $badgeClass . '">' . $badgeText . '</span>',
        'identitas' => $identitas,
        'sections' => array_values($sections),
        'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType($pipeline['entries'])),
        'validation_errors' => $validation['errors'],
        'validation_warnings' => $validation['warnings'],
        'url_sync' => url([ADMIN, 'satu_sehat', 'ermigdsync']),
        'url_bundle' => url([ADMIN, 'satu_sehat', 'ermigdbundle', $noRawatEnc]),
        'url_mapping' => url([ADMIN, 'satu_sehat', 'ermigdmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermigd']),
      ], 'ermigd', 'ERM IGD', 'IGD');
    }

    $tgl_awal = isset($_GET['tgl_awal']) ? (string) $_GET['tgl_awal'] : date('Y-m-01');
    $tgl_akhir = isset($_GET['tgl_akhir']) ? (string) $_GET['tgl_akhir'] : date('Y-m-d');
    $cari = trim((string) ($_GET['cari'] ?? ''));
    $filter_status = trim((string) ($_GET['status_kirim'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $filters = [
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'status_kirim' => $filter_status,
    ];
    $total = $service->countVisits($filters);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $rows = $service->getVisitList($filters, $perPage, ($page - 1) * $perPage);

    foreach ($rows as $i => $row) {
      $enc = convertNorawat((string) ($row['no_rawat'] ?? ''));
      list($badgeClass, $badgeText) = $this->_ermBadge($row['status_kirim'] ?? '');
      $rows[$i]['badge_class'] = $badgeClass;
      $rows[$i]['badge_text'] = $badgeText;
      $rows[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermigd', $enc]);
      $rows[$i]['url_bundle'] = url([ADMIN, 'satu_sehat', 'ermigdbundle', $enc]);
      $rows[$i]['url_mapping'] = url([ADMIN, 'satu_sehat', 'ermigdmapping', $enc]);
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d kunjungan', $start, $end, $total)
      : 'Tidak ada kunjungan';

    return $this->_ermDraw('erm.html', [
      'detail' => '',
      'rows' => $rows,
      'rows_count' => count($rows),
      'showing' => $showing,
      'tgl_awal' => $tgl_awal,
      'tgl_akhir' => $tgl_akhir,
      'cari' => $cari,
      'filter_status' => $filter_status,
      'sel_all' => $filter_status === '' ? 'selected' : '',
      'sel_belum' => $filter_status === 'belum' ? 'selected' : '',
      'sel_terkirim' => $filter_status === 'terkirim' ? 'selected' : '',
      'sel_gagal' => $filter_status === 'gagal' ? 'selected' : '',
      'sel_invalid' => $filter_status === 'invalid' ? 'selected' : '',
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermigd']), $page, $totalPages, [
        'tgl_awal' => $tgl_awal,
        'tgl_akhir' => $tgl_akhir,
        'cari' => $cari,
        'status_kirim' => $filter_status,
      ]),
    ], 'ermigd', 'ERM IGD', 'IGD');
  }

  /** Pratinjau Bundle transaction ERM IGD. */
  public function getErmigdbundle($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermIgd();
    if ($no_rawat === null || $no_rawat === '') {
      return $this->_ermDraw('erm.bundle.html', ['no_rawat' => ''], 'ermigd', 'ERM IGD', 'IGD');
    }

    $no_rawat = $service->normalizeNoRawat($no_rawat);
    $emr = $service->getEmr($no_rawat);
    if (empty($emr['reg_periksa'])) {
      $this->notify('failure', 'Kunjungan IGD %s tidak ditemukan.', $no_rawat);
      redirect(url([ADMIN, 'satu_sehat', 'ermigd']));
    }

    $bundle = $service->buildTransactionBundle($no_rawat);
    $validator = new \Plugins\Satu_Sehat\Services\SatuSehatValidator();
    $validation = $validator->validate(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []);
    $bundleJson = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return $this->_ermDraw('erm.bundle.html', [
      'no_rawat' => $no_rawat,
      'no_rawat_enc' => convertNorawat($no_rawat),
      'bundle_json' => htmlspecialchars((string) $bundleJson, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
      'jumlah_entry' => count(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : []),
      'resource_summary' => $this->_ermSummaryList(\Plugins\Satu_Sehat\Services\SatuSehatBundleBuilder::groupIdsByType(is_array($bundle['entry'] ?? null) ? $bundle['entry'] : [])),
      'validation_errors' => $validation['errors'],
      'validation_warnings' => $validation['warnings'],
      'url_sync' => url([ADMIN, 'satu_sehat', 'ermigdsync']),
      'url_back' => url([ADMIN, 'satu_sehat', 'ermigd', convertNorawat($no_rawat)]),
    ], 'ermigd', 'ERM IGD', 'IGD');
  }

  /** Log sinkronisasi ERM IGD (semua kunjungan / per no_rawat). */
  public function getErmigdlog($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermIgd();
    $filter = ($no_rawat !== null && $no_rawat !== '') ? $service->normalizeNoRawat($no_rawat) : null;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 20;

    $sync = $this->_ermSync($service);
    $total = $sync->countLogs($filter);
    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
      $page = $totalPages;
    }
    $logs = $sync->getLogs($filter, $perPage, ($page - 1) * $perPage);

    foreach ($logs as $i => $row) {
      list($badgeClass) = $this->_ermBadge($row['status'] ?? '');
      $logs[$i]['badge_class'] = $badgeClass;
      $logs[$i]['status_text'] = strtoupper((string) ($row['status'] ?? ''));
      $logs[$i]['url_detail'] = url([ADMIN, 'satu_sehat', 'ermigd', convertNorawat((string) ($row['no_rawat'] ?? ''))]);
      $logs[$i]['request'] = $this->_ermPrettify((string) ($row['request'] ?? ''));
      $logs[$i]['response'] = $this->_ermPrettify((string) ($row['response'] ?? ''));
    }

    $start = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
    $end = min($page * $perPage, $total);
    $showing = $total > 0
      ? sprintf('Menampilkan %d-%d dari %d log', $start, $end, $total)
      : 'Belum ada log';

    return $this->_ermDraw('erm.log.html', [
      'logs' => $logs,
      'logs_count' => count($logs),
      'no_rawat' => (string) ($filter ?? ''),
      'showing' => $showing,
      'pagination' => $this->_ermPagination(url([ADMIN, 'satu_sehat', 'ermigdlog']), $page, $totalPages, [
        'no_rawat' => (string) ($filter ?? ''),
      ]),
    ], 'ermigd', 'ERM IGD', 'IGD');
  }

  /** Mapping resource SATUSEHAT per kunjungan IGD + kesiapan mapping master. */
  public function getErmigdmapping($no_rawat = null)
  {
    $this->_ermAssets();
    $service = $this->_ermIgd();
    $vars = [
      'no_rawat' => '',
      'counters' => $this->_ermCounters(),
    ];

    if ($no_rawat !== null && $no_rawat !== '') {
      $no_rawat = $service->normalizeNoRawat($no_rawat);
      $emr = $service->getEmr($no_rawat);
      if (empty($emr['reg_periksa'])) {
        $this->notify('failure', 'Kunjungan IGD %s tidak ditemukan.', $no_rawat);
        redirect(url([ADMIN, 'satu_sehat', 'ermigd']));
      }

      $visitMapping = $service->mapping()->getVisitMapping($no_rawat);
      $sections = $service->getErmSections($no_rawat);
      list($badgeClass, $badgeText) = $this->_ermBadge($visitMapping['status_kirim'] ?? '');
      $resourceMap = json_decode((string) ($visitMapping['resource_map'] ?? ''), true);
      $noRawatEnc = convertNorawat($no_rawat);

      $vars = array_merge($vars, [
        'no_rawat' => $no_rawat,
        'no_rawat_enc' => $noRawatEnc,
        'identitas' => $sections['identitas_pasien']['rows'],
        'badge_class' => $badgeClass,
        'status_text' => $badgeText,
        'patient_id' => (string) ($visitMapping['patient_id'] ?? ($emr['mapping']['patient_id'] ?? '')),
        'encounter_id' => (string) ($visitMapping['encounter_id'] ?? ''),
        'practitioner_id' => (string) ($visitMapping['practitioner_id'] ?? ($emr['mapping']['practitioner_id'] ?? '')),
        'location_id' => (string) ($visitMapping['location_id'] ?? ($emr['mapping']['location_id'] ?? '')),
        'organization_id' => (string) ($visitMapping['organization_id'] ?? ($emr['mapping']['organization_id'] ?? '')),
        'has_resource_map' => is_array($resourceMap) && !empty($resourceMap),
        'resource_map_json' => is_array($resourceMap)
          ? htmlspecialchars(json_encode($resourceMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_HTML5, 'UTF-8')
          : '',
        'url_save' => url([ADMIN, 'satu_sehat', 'ermigdmapping', $noRawatEnc]),
        'url_back' => url([ADMIN, 'satu_sehat', 'ermigd', $noRawatEnc]),
      ]);
    }

    return $this->_ermDraw('erm.mapping.html', $vars, 'ermigd', 'ERM IGD', 'IGD');
  }

  /** Sinkronisasi (ajax): kirim Bundle transaction ERM IGD ke SATUSEHAT. */
  public function postErmigdsync($no_rawat = null)
  {
    header('Content-Type: application/json; charset=utf-8');
    $service = $this->_ermIgd();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      http_response_code(422);
      echo json_encode(['status' => 'error', 'message' => 'No. rawat wajib diisi.'], JSON_UNESCAPED_UNICODE);
      exit;
    }

    $result = $this->_ermSync($service)->sync($no_rawat);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  /** Simpan mapping resource SATUSEHAT per kunjungan IGD. */
  public function postErmigdmapping($no_rawat = null)
  {
    $service = $this->_ermIgd();
    if ($no_rawat === null || $no_rawat === '') {
      $no_rawat = (string) ($_POST['no_rawat'] ?? '');
    }
    $no_rawat = $service->normalizeNoRawat($no_rawat);
    if ($no_rawat === '') {
      $this->notify('failure', 'No. rawat wajib diisi.');
      redirect(url([ADMIN, 'satu_sehat', 'ermigdmapping']));
    }

    $fields = [];
    foreach (['patient_id', 'encounter_id', 'practitioner_id', 'location_id', 'organization_id'] as $field) {
      $fields[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $service->mapping()->saveVisitMapping($no_rawat, $fields);
    $this->notify('success', 'Mapping resource SATUSEHAT untuk %s telah disimpan.', $no_rawat);
    redirect(url([ADMIN, 'satu_sehat', 'ermigdmapping', convertNorawat($no_rawat)]));
  }

  // ------------------------------------------------------------------
  // Hook untuk ErmFromSatuSehatHelper (plugin klaim_bpjs_satusehat).
  // ------------------------------------------------------------------

  private function _getEmrByNoRawat($no_rawat)
  {
    return $this->_ermRalan()->getEmr($no_rawat);
  }

  private function _buildLocalEncounterFhir($no_rawat, $emr = null, $ermType = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'encounter', $ermType, $emr);
  }

  private function _buildLocalConditionFhir($no_rawat, $emr = null, $encounter = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'condition', null, $emr);
  }

  private function _buildLocalClinicalImpressionFhir($no_rawat, $emr = null, $encounter = null, $condition = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'clinical_impression', null, $emr);
  }

  private function _buildLocalProcedureFhir($no_rawat, $emr = null, $encounter = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'procedure', null, $emr);
  }

  private function _buildLocalMedicationFhir($no_rawat, $emr = null, $encounter = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'medication', null, $emr);
  }

  private function _buildLocalLaboratoryFhir($no_rawat, $emr = null, $encounter = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'laboratory', null, $emr);
  }

  private function _buildLocalRadiologyFhir($no_rawat, $emr = null, $encounter = null)
  {
    return $this->_ermRalan()->hookGroup($no_rawat, 'radiology', null, $emr);
  }

  private function _buildCompositionBundle($no_rawat, $emr = null, $payloads = null)
  {
    return $this->_ermRalan()->buildDocumentBundle($no_rawat, is_array($payloads) ? $payloads : null);
  }

  public function getSsrmeBaseUrl()
  {
    $customUrl = !empty($this->ssrme_url) ? $this->ssrme_url : $this->settings->get('satu_sehat.ssrme_url');
    if (!empty($customUrl)) {
      return rtrim($customUrl, '/');
    }
    $authUrl = !empty($this->authurl) ? $this->authurl : $this->settings->get('satu_sehat.authurl');
    if (strpos((string)$authUrl, '-stg') !== false || strpos((string)$authUrl, 'dto.') !== false) {
      return 'https://api-satusehat-stg.dto.kemkes.go.id/ssrme/v2';
    }
    return 'https://api-satusehat.kemkes.go.id/ssrme/v2';
  }

public function callSsrme($endpoint, array $payload)
{
  $token = $this->getAccessToken();
  if (empty($token)) {
    $token = $this->getAccessToken(true);
  }
  if (empty($token)) {
    return [
      'http_code' => 401,
      'error' => 'Gagal mendapatkan OAuth2 Access Token Satu Sehat. Periksa Client ID & Secret Key.',
      'data' => null
    ];
  }
  $url = $this->getSsrmeBaseUrl() . '/' . ltrim($endpoint, '/');
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => [
      'Authorization: Bearer ' . $token,
      'Content-Type: application/json',
      'Accept: application/json'
    ],
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false
  ]);
  $response = curl_exec($ch);
  $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $curlError = curl_error($ch);
  curl_close($ch);
  if ($curlError) {
    return [
      'http_code' => 500,
      'error' => 'cURL Error: ' . $curlError,
      'data' => null
    ];
  }
  $decoded = json_decode($response, true);
  return [
    'http_code' => $httpCode,
    'raw' => $response,
    'data' => $decoded
  ];
}

public function resolveSsrmePayload($no_rawat)
{
  $no_rawat = revertNoRawat($no_rawat);
  $no_rkm_medis = $this->core->getRegPeriksaInfo('no_rkm_medis', $no_rawat);
  if (empty($no_rkm_medis)) {
    return [
      'success' => false,
      'message' => 'Data registrasi tidak ditemukan untuk No. Rawat: ' . $no_rawat
    ];
  }
  $no_ktp_pasien = $this->core->getPasienInfo('no_ktp', $no_rkm_medis);
  $nama_pasien = $this->core->getPasienInfo('nm_pasien', $no_rkm_medis);
  // Ambil IHS Pasien
  $patient_id = '';
  if (!empty($no_ktp_pasien)) {
    $pResp = $this->getPatient($no_ktp_pasien);
    $pJson = json_decode($pResp, true);
    if (!empty($pJson['entry'][0]['resource']['id'])) {
      $patient_id = $pJson['entry'][0]['resource']['id'];
    }
  }
  // Fallback: jika belum dapat, coba ambil dari riwayat Encounter yang tersimpan
  if (empty($patient_id)) {
    $ss_response = $this->db('mlite_satu_sehat_response')->where('no_rawat', $no_rawat)->oneArray();
    if (!empty($ss_response['id_encounter'])) {
      $enc_curl = curl_init();
      curl_setopt_array($enc_curl, [
        CURLOPT_URL => $this->fhirurl . '/Encounter/' . $ss_response['id_encounter'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
          'Content-Type: application/json',
          'Authorization: Bearer ' . $this->getAccessToken(),
        ],
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false
      ]);
      $enc_raw = curl_exec($enc_curl);
      curl_close($enc_curl);
      $enc_json = json_decode($enc_raw, true);
      if (!empty($enc_json['subject']['reference'])) {
        $patient_id = str_replace('Patient/', '', $enc_json['subject']['reference']);
      }
    }
  }
  // Ambil Praktisi / Dokter
  $kd_dokter = $this->core->getRegPeriksaInfo('kd_dokter', $no_rawat);
  $practitioner_id = '';
  $mappingPraktisi = $this->db('mlite_satu_sehat_mapping_praktisi')->select('practitioner_id')->where('kd_dokter', $kd_dokter)->oneArray();
  if (!empty($mappingPraktisi['practitioner_id'])) {
    $practitioner_id = $mappingPraktisi['practitioner_id'];
  } else {
    $nik_dokter = $this->core->getPegawaiInfo('no_ktp', $kd_dokter);
    if (!empty($nik_dokter)) {
      $dResp = $this->getPractitioner($nik_dokter);
      $dJson = json_decode($dResp, true);
      if (!empty($dJson['entry'][0]['resource']['id'])) {
        $practitioner_id = $dJson['entry'][0]['resource']['id'];
      }
    }
  }
  $nama_dokter = $this->core->getPegawaiInfo('nama', $kd_dokter);
  if (empty($nama_dokter)) {
    $nama_dokter = $this->core->getDokterInfo('nm_dokter', $kd_dokter);
  }
  if (empty($nama_dokter)) {
    $nama_dokter = 'Dokter Pemeriksa';
  }
  // Ambil Organization
  $organization_id = !empty($this->organizationid) ? $this->organizationid : $this->settings->get('satu_sehat.organizationid');
  $organization_name = $this->settings->get('settings.nama_instansi') ?: 'Fasilitas Pelayanan Kesehatan';
  $baseInfo = [
    'no_rawat' => $no_rawat,
    'no_rkm_medis' => $no_rkm_medis,
    'nama_pasien' => $nama_pasien,
    'no_ktp_pasien' => $no_ktp_pasien,
    'nama_dokter' => $nama_dokter,
    'patient_id' => $patient_id,
    'practitioner_id' => $practitioner_id,
    'organization_id' => $organization_id,
    'organization_name' => $organization_name
  ];
  if (empty($patient_id)) {
    return [
      'success' => false,
      'message' => 'Pasien "' . $nama_pasien . '" (NIK: ' . ($no_ktp_pasien ?: '-') . ') belum memiliki IHS Number di Satu Sehat. Pastikan NIK pasien valid dan telah terdaftar di Kemenkes RI.',
      'info' => $baseInfo
    ];
  }
  if (empty($practitioner_id)) {
    return [
      'success' => false,
      'message' => 'IHS Praktisi untuk dokter "' . $nama_dokter . '" belum ditemukan. Silakan petakan dokter di menu Mapping Praktisi Satu Sehat.',
      'info' => $baseInfo
    ];
  }
  if (empty($organization_id)) {
    return [
      'success' => false,
      'message' => 'Organization ID Satu Sehat belum diatur di menu Pengaturan Satu Sehat.',
      'info' => $baseInfo
    ];
  }
  return [
    'success' => true,
    'payload' => [
      'patient_id' => (string) $patient_id,
      'patient_name' => (string) $nama_pasien,
      'practitioner_id' => (string) $practitioner_id,
      'practitioner_name' => (string) $nama_dokter,
      'organization_id' => (string) $organization_id,
      'organization_name' => (string) $organization_name
    ],
    'info' => $baseInfo
  ];
}

public function postRmeApi($no_rawat = null)
{
  header('Content-Type: application/json');
  if (empty($no_rawat)) {
    $no_rawat = isset($_POST['no_rawat']) ? $_POST['no_rawat'] : (isset($_GET['no_rawat']) ? $_GET['no_rawat'] : '');
  }
  if (empty($no_rawat)) {
    echo json_encode(['status' => 'error', 'message' => 'No. Rawat tidak boleh kosong']);
    exit();
  }
  $resolved = $this->resolveSsrmePayload($no_rawat);
  if (!$resolved['success']) {
    echo json_encode([
      'status' => 'error',
      'message' => $resolved['message'],
      'info' => $resolved['info'] ?? null
    ]);
    exit();
  }
  $payload = $resolved['payload'];
  // 1. Coba Buka RME Nasional (SHL - Shared Health Link)
  $shlRes = $this->callSsrme('/ntl/shl', $payload);
  $httpCode = $shlRes['http_code'] ?? 0;
  $shlData = $shlRes['data'] ?? [];
  if ($httpCode === 200 && !empty($shlData['data']['shlinkUrl'])) {
    echo json_encode([
      'status' => 'success',
      'type' => 'shl',
      'shlinkUrl' => $shlData['data']['shlinkUrl'],
      'message' => 'Akses RME Nasional berhasil dibuka.',
      'info' => $resolved['info']
    ]);
    exit();
  }
  // 2. Jika Consent Required (403 atau pesan CONSENT_REQUIRED)
  $msg = $shlData['meta']['message'] ?? ($shlData['message'] ?? '');
  if ($httpCode === 403 || stripos($msg, 'CONSENT_REQUIRED') !== false) {
    // Panggil CHL (Consent Health Link)
    $chlRes = $this->callSsrme('/ntl/chl', $payload);
    $chlData = $chlRes['data'] ?? [];
    $chlHttpCode = $chlRes['http_code'] ?? 0;
    if ($chlHttpCode === 200 && !empty($chlData['data']['verificationUrl'])) {
      $verificationUrl = $chlData['data']['verificationUrl'];
      $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=' . urlencode($verificationUrl);
      echo json_encode([
        'status' => 'consent_required',
        'type' => 'chl',
        'verificationUrl' => $verificationUrl,
        'qrCodeUrl' => $qrCodeUrl,
        'message' => 'Persetujuan Pasien Diperlukan (Consent Required). Minta pasien memindai QR Code atau membuka tautan persetujuan Satu Sehat Mobile.',
        'info' => $resolved['info']
      ]);
      exit();
    } else {
      $chlErrMsg = $chlData['meta']['message'] ?? ($chlData['message'] ?? ($chlRes['error'] ?? 'Gagal membuat Consent Health Link'));
      echo json_encode([
        'status' => 'error',
        'message' => 'Persetujuan pasien diperlukan, namun gagal membuat link persetujuan: ' . $chlErrMsg,
        'detail' => $chlData,
        'info' => $resolved['info']
      ]);
      exit();
    }
  }
  // 3. Error lainnya dari Satu Sehat
  $errMsg = $shlData['meta']['message'] ?? ($shlData['message'] ?? ($shlRes['error'] ?? ('Gagal membuka RME Nasional (HTTP ' . $httpCode . ')')));
  echo json_encode([
    'status' => 'error',
    'message' => $errMsg,
    'detail' => $shlData,
    'info' => $resolved['info']
  ]);
  exit();
}

public function getRme($no_rawat = null)
{
  if (!empty($no_rawat)) {
    $no_rawat = revertNoRawat($no_rawat);
    $resolved = $this->resolveSsrmePayload($no_rawat);
    echo $this->draw('rme.html', [
      'no_rawat' => htmlspecialchars_array($no_rawat),
      'resolved' => htmlspecialchars_array($resolved),
      'ssrme_base_url' => $this->getSsrmeBaseUrl()
    ]);
    exit();
  }
  $this->_addHeaderFiles();
  // Halaman Standalone RME Nasional
  $tanggal_awal = isset($_GET['tanggal_awal']) ? $_GET['tanggal_awal'] : (isset($_POST['tanggal_awal']) ? $_POST['tanggal_awal'] : date('Y-m-d'));
  $tanggal_akhir = isset($_GET['tanggal_akhir']) ? $_GET['tanggal_akhir'] : (isset($_POST['tanggal_akhir']) ? $_POST['tanggal_akhir'] : date('Y-m-d'));
  $status_lanjut = isset($_GET['status_lanjut']) ? $_GET['status_lanjut'] : (isset($_POST['status_lanjut']) ? $_POST['status_lanjut'] : 'Ralan');
  $query = $this->db('reg_periksa')
    ->join('pasien', 'pasien.no_rkm_medis=reg_periksa.no_rkm_medis')
    ->join('dokter', 'dokter.kd_dokter=reg_periksa.kd_dokter')
    ->join('poliklinik', 'poliklinik.kd_poli=reg_periksa.kd_poli')
    ->select([
      'reg_periksa.no_rawat',
      'reg_periksa.no_rkm_medis',
      'reg_periksa.tgl_registrasi',
      'reg_periksa.jam_reg',
      'reg_periksa.status_lanjut',
      'reg_periksa.stts',
      'pasien.nm_pasien',
      'pasien.no_ktp',
      'dokter.nm_dokter',
      'poliklinik.nm_poli'
    ])
    ->where('reg_periksa.tgl_registrasi', '>=', $tanggal_awal)
    ->where('reg_periksa.tgl_registrasi', '<=', $tanggal_akhir);
  if (!empty($status_lanjut)) {
    $query->where('reg_periksa.status_lanjut', $status_lanjut);
  }
  $pasien_list = $query->desc('reg_periksa.jam_reg')->toArray();
  return $this->draw('rme_manage.html', [
    'pasien_list' => $pasien_list,
    'tanggal_awal' => $tanggal_awal,
    'tanggal_akhir' => $tanggal_akhir,
    'status_lanjut' => $status_lanjut,
    'ssrme_base_url' => $this->getSsrmeBaseUrl()
  ]);
}

  private function _addHeaderFiles()
  {
    $this->core->addCSS(url('assets/css/dataTables.bootstrap.min.css'));
    $this->core->addCSS(url('assets/css/fixedColumns.dataTables.min.css'));
    $this->core->addJS(url('assets/jscripts/jquery.dataTables.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.bootstrap.min.js'));
    $this->core->addJS(url('assets/jscripts/dataTables.fixedColumns.min.js'));
    $this->core->addCSS(url('assets/css/bootstrap-datetimepicker.css'));
    $this->core->addJS(url('assets/jscripts/moment-with-locales.js'));
    $this->core->addJS(url('assets/jscripts/bootstrap-datetimepicker.js'));
  }
}
