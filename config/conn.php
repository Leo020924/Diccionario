<?php
define('DB_HOST', '172.16.1.81');
define('DB_USERNAME', 'si_vaol');
define('DB_PASSWORD', 's1_v40l');
define('DB_NAME', 'snib');
define('DB_TABLE_NAME', 'informaciongeoportal_siya');

$conn = mysqli_connect(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
$rutaLocalXml = __DIR__ . '/../data/output.xml';

if (!file_exists($rutaLocalXml)) {
    @mkdir(dirname($rutaLocalXml), 0777, true);
    $contenidoGit = @file_get_contents('https://raw.githubusercontent.com/Leo020924/DiccionarioEdit-XML/refs/heads/main/output.xml');
    if ($contenidoGit) {
        file_put_contents($rutaLocalXml, $contenidoGit);
    }
}

$url = $rutaLocalXml;
$sqlUrl = 'https://raw.githubusercontent.com/Leo020924/DiccionarioEdit-XML/refs/heads/main/consulta.sql';
$sqlContent = @file_get_contents($sqlUrl);
$xmlRaw = @file_get_contents($url);
?>