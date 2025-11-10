<?php

$titles = [];
$links = [];

const GOOGLE_DRIVE_LINK = "https://drive.google.com/uc?export=download&id=";

const DIR_SAVE_FILES = "files/";

getDataFromCSV($argv[1] ?? "arquivo.csv", $titles, $links);
downloadFiles(DIR_SAVE_FILES, $titles, $links);

exit("Todos os arquivos baixados com sucesso");

function downloadFiles(string $path_to_save, array $titles, array $links): void
{
    $path_to_save = ActualDir() . $path_to_save ?? "";

    if (!is_dir($path_to_save))
        mkdir($path_to_save, 0777, true);

    $mh = curl_multi_init();

    $chs = [];

    foreach ($links as $index => $link) {
        $url = parse_url($link, PHP_URL_PATH);
        $parts = explode('/', $url);
        $id = $parts[3];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => GOOGLE_DRIVE_LINK . $id,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) " .
                "AppleWebKit/537.36 (KHTML, like Gecko) " .
                "Chrome/120.0 Safari/537.36",
        ]);

        $chs[$index] = $ch;
        curl_multi_add_handle($mh, $ch);
    }

    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh);
    } while ($running > 0);

    foreach ($chs as $index => $ch) {
        $file_content = curl_multi_getcontent($ch);
        if ($file_content === false) {
            throw new Exception("Erro ao baixar: " . $titles[$index]);
        }
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        if (!$contentType || $contentType === 'application/octet-stream') {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $contentType = $finfo->buffer($file_content);
        }

        $mimeMap = [
            'image/jpeg' => '.jpg',
            'image/png'  => '.png',
            'application/pdf' => '.pdf',
        ];
        $ext = $mimeMap[$contentType] ?? '.bin';

        file_put_contents($path_to_save . "/" . $titles[$index] . $ext, $file_content);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }

    curl_multi_close($mh);
}

function ActualDir(?string $archive = null): string
{
    $array_path = explode("/", $_SERVER["SCRIPT_NAME"]);
    array_splice($array_path, -1, 1);
    return implode("/", $array_path) . "/" . ($archive ?? "");
}

function checkCSVFile(string $archive): void
{
    if (empty($archive))
        throw new Exception("Arquivo CSV não informado.");

    if (!str_contains($archive, "csv"))
        $archive .= ".csv";

    if (!file_exists($archive) || !is_readable($archive))
        throw new Exception("Erro ao abrir o arquivo: não localizado ou sem permissão de leitura: " . ActualDir($archive));
}

function getDataFromCSV(string $archive, array &$titles, array &$links): void
{
    checkCSVFile($archive);
    $row = 0;
    if (($handle = fopen($archive, "r")) !== false) {
        while (($data = fgetcsv($handle, 1000)) !== false) {
            $row++;
            if ($row >= 2)
                if (!empty($data[1]) && filterUrls($data[1])) {
                    $titles[$row - 1] = $data[0];
                    $links[$row - 1] = $data[1];
                }
        }
        fclose($handle);
        return;
    }
    throw new Exception("Erro ao abrir o arquivo: não localizado ou sem permissão de leitura: " . ActualDir($archive));
}

function filterUrls(string $url): bool
{
    $filters = ['https://drive.google.com/file/'];

    if (empty($url) || !array_filter($filters, fn($filter) => str_starts_with($url, $filter)))
        return 0;
    return 1;
}
