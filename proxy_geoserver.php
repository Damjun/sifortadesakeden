<?php
header("Access-Control-Allow-Origin: *");

$baseUrl = "http://localhost:8080/geoserver/nurc/wms";

if (empty($_SERVER["QUERY_STRING"])) {
    header("Content-Type: application/json");
    echo json_encode([
        "error" => true,
        "message" => "Query kosong. Proxy sudah terbaca."
    ]);
    exit;
}

$url = $baseUrl . "?" . $_SERVER["QUERY_STRING"];

$response = @file_get_contents($url);

if ($response === false) {
    header("Content-Type: application/json");
    echo json_encode([
        "error" => true,
        "message" => "Gagal mengambil data dari GeoServer.",
        "url" => $url
    ]);
    exit;
}

echo $response;
?>