<?php
// Proxy untuk Nominatim (search & reverse)
ini_set('display_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('UTC');


$contact_email = 'jasonkurnia32@gmail.com';
$user_agent    = 'mamamteluss/1.0 (+'.$contact_email.')';

// Header respon dasar
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$params      = $_GET;
$target_base = 'https://nominatim.openstreetmap.org/';

// ===== Bangun URL ke Nominatim =====
if (isset($params['reverse']) && ($params['reverse'] == '1' || $params['reverse'] === 'true')) {
    $lat = isset($params['lat']) ? $params['lat'] : null;
    $lon = isset($params['lon']) ? $params['lon'] : (isset($params['lng']) ? $params['lng'] : null);

    if ($lat === null || $lon === null) {
        http_response_code(400);
        echo json_encode(['error' => 'lat and lon required for reverse']);
        exit;
    }

    $query = http_build_query([
        'format'         => 'jsonv2',
        'addressdetails' => 1,
        'lat'            => $lat,
        'lon'            => $lon
    ]);
    $target = $target_base . 'reverse?' . $query;
} else {
    if (!isset($params['q']) || trim($params['q']) === '') {
        http_response_code(400);
        echo json_encode(['error' => 'q parameter required']);
        exit;
    }

    $safe = [];
    $safe['q']      = $params['q'];
    $safe['format'] = isset($params['format']) ? $params['format'] : 'jsonv2';
    if (!isset($params['addressdetails'])) $safe['addressdetails'] = 1;
    if (isset($params['limit'])) $safe['limit'] = intval($params['limit']);
    if (isset($params['countrycodes'])) $safe['countrycodes'] = $params['countrycodes'];

    $allowed_extra = ['viewbox','bounded','accept-language','polygon_geojson'];
    foreach ($allowed_extra as $k) {
        if (isset($params[$k])) $safe[$k] = $params[$k];
    }

    $target = $target_base . 'search?' . http_build_query($safe);
}

// ===== Fungsi fetch URL =====
function fetch_url($url, $user_agent, $contact_email, &$http_status = null, &$err = null) {
    if (function_exists('curl_version')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

        // WAJIB untuk Nominatim
        curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "From: $contact_email"
        ]);

        // UNTUK LOCALHOST TESTING: matikan verifikasi SSL.
        // Kalau sudah di server produksi, lebih bagus kalau dinyalakan lagi.
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

        $resp = curl_exec($ch);
        if ($resp === false) {
            $err = curl_error($ch);
        }
        $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $resp;
    }

    // fallback file_get_contents
    $opts = [
        "http" => [
            "method"  => "GET",
            "header"  =>
                "User-Agent: $user_agent\r\n" .
                "From: $contact_email\r\n",
            "timeout" => 15
        ],
        "ssl" => [
            "verify_peer"      => false,
            "verify_peer_name" => false
        ]
    ];
    $context = stream_context_create($opts);
    set_error_handler(function($errno, $errstr) use (&$err){ $err = $errstr; });
    $resp = @file_get_contents($url, false, $context);
    restore_error_handler();

    $http_status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('#HTTP/\d+\.\d+\s+(\d+)#', $h, $m)) {
                $http_status = intval($m[1]);
                break;
            }
        }
    }
    return $resp;
}

// ===== Eksekusi ke Nominatim =====
$http_status = 0;
$curl_err    = null;
$resp        = fetch_url($target, $user_agent, $contact_email, $http_status, $curl_err);

// Gagal total (tidak ada respon)
if ($resp === false || $resp === null) {
    http_response_code(502);
    echo json_encode([
        'error'  => 'Failed contacting Nominatim',
        'detail' => $curl_err ?: 'unknown error',
        'status' => $http_status
    ]);
    exit;
}

// Kalau status 4xx/5xx, jangan sembunyiin — kirim pesan jelas ke front-end
if ($http_status >= 400) {
    http_response_code($http_status);
    $trim = trim($resp);
    if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
        // sudah JSON, kirim saja
        echo $resp;
    } else {
        echo json_encode([
            'error'        => 'Upstream error from Nominatim',
            'http_status'  => $http_status,
            'upstreamBody' => substr($trim, 0, 1000),
            'note'         => 'Ini 503 dari server Nominatim / jaringan kamu, bukan dari PHP/JS.'
        ]);
    }
    exit;
}

// Sukses → forward body apa adanya
http_response_code(200);
echo $resp;
exit;
