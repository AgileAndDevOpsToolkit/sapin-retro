<?php
declare(strict_types=1);
const ADMIN_PASSWORD = 'Sapin2026!';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
function reply(mixed $value, int $status = 200): never {
    http_response_code($status);
    if ($status !== 204) echo json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $status = 400): never {
    reply(['error'=>$msg], $status);
}
function noteText(array $data): string {
    $s = $data['text'] ?? null;
    if (!is_string($s) || !preg_match('/\A.{0,1000}\z/us', $s)) fail('Texte invalide ou trop long.');
    return $s;
}
function geometry(array $data, string $type): array {
    $limits = ['x'=>[0,900], 'y'=>[0,900]];
    if ($type === 'guirlande') $limits += ['w'=>[130,760], 'h'=>[52,310], 'angle'=>[-180,180]];
    $out = [];
    foreach ($limits as $key=>[$min,$max]) {
        $n = $data[$key] ?? null;
        if ((!is_int($n) && !is_float($n)) || !is_finite($n) || $n<$min || $n>$max) fail('Position invalide.');
        $out[$key] = round($n,2);
    }
    return $out;
}
try {
    $write = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($write) {
        if (explode(';',$_SERVER['CONTENT_TYPE'] ?? '')[0] !== 'application/json') fail('JSON requis.',415);
        $raw = file_get_contents('php://input',false,null,0,16385);
        if (strlen($raw)>16384) fail('Requête trop longue.',413);
        $data = json_decode($raw,true);
        if (!is_array($data)) fail('Requête invalide.');
        $action = $data['action'] ?? '';
        if ($action === 'create' && (!is_string($data['password'] ?? null) ||
            !hash_equals(ADMIN_PASSWORD,$data['password']))) fail('Mot de passe incorrect.',403);
    } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $data = $_GET;
        $action = 'read';
    } else fail('Méthode refusée.',405);
    $dir = dirname(__DIR__).'/data';
    if (!is_dir($dir) && !@mkdir($dir,0750) && !is_dir($dir)) throw new RuntimeException();
    // Stable lock across atomic replacements of the JSON file.
    $lock = fopen("$dir/.lock",'c');
    if (!flock($lock,$write ? LOCK_EX : LOCK_SH)) throw new RuntimeException();
    $file = "$dir/boards.json";
    $db = is_file($file) ? json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR) : [];
    if (!is_array($db)) throw new RuntimeException();
    if ($action === 'create') {
        do {
            $code = '';
            for ($i=0;$i<8;$i++) $code .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0,31)];
        } while (isset($db[$code]));
        $db[$code] = ['code'=>$code,'revision'=>1,'items'=>[]];
    } else {
        $code = $data['code'] ?? '';
        if (!is_string($code) || !preg_match('/^[A-Z2-9]{8}$/D',$code) || !isset($db[$code])) fail('Session introuvable.',404);
    }
    $board = &$db[$code];
    if (!$write) {
        if (($data['since'] ?? '') === (string)$board['revision']) reply(null,204);
        reply($board);
    }
    if ($action === 'add') {
        $type = $data['type'] ?? '';
        if (!in_array($type,['boule','guirlande','étoile'],true)) fail('Type invalide.');
        $board['items'][] = ['id'=>bin2hex(random_bytes(12)), 'type'=>$type,'text'=>noteText($data)] + geometry($data,$type);
    } elseif ($action !== 'create') {
        $idx = array_search($data['id'] ?? '', array_column($board['items'],'id'),true);
        if ($idx === false) fail('Cette décoration a été supprimée.',409);
        $item = &$board['items'][$idx];
        if ($action === 'move') {
            $item = array_replace($item,geometry($data,$item['type']));
        } elseif ($action === 'edit' || $action === 'delete') {
            if (($data['previous'] ?? null) !== $item['text']) fail('Texte modifié ailleurs. Copie ton brouillon et rouvre la décoration.',409);
            if ($action === 'edit') $item['text'] = noteText($data);
            else array_splice($board['items'],$idx,1);
        } else fail('Action invalide.');
    }
    if ($action !== 'create') $board['revision']++;
    $json = json_encode($db,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    if (file_put_contents("$file.tmp",$json) !== strlen($json) || !rename("$file.tmp",$file)) throw new RuntimeException();
    reply($board);
} catch (Throwable $e) {
    error_log($e->getMessage());
    fail('Stockage indisponible.',500);
}
