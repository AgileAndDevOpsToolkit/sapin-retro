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
function appearance(array $data,string $type,array $old=[]): array {
    $color=$data['color'] ?? $old['color'] ?? null;
    $locked=$data['locked'] ?? $old['locked'] ?? false;
    if (!is_bool($locked) || ($color!==null && (!is_string($color) || !preg_match('/^#[a-fA-F0-9]{6}$/D',$color)))) fail('Style invalide.');
    $style=['locked'=>$locked,'color'=>$color,'version'=>($old['version'] ?? 0)+1];
    if ($type==='texte') {
        $size=$data['size'] ?? 36;
        if (!is_int($size) || $size<12 || $size>160) fail('Taille entre 12 et 160 px.');
        if (trim(str_replace('**','',noteText($data)))==='') fail('Écris un texte.');
        $style['size']=$size;
    }
    return $style;
}
function geometry(array $data, string $type): array {
    $range=$type==='texte' ? [-1000000,1000000] : [0,1800];
    $limits = ['x'=>$range, 'y'=>$range];
    if ($type === 'guirlande') $limits += ['w'=>[130,1700], 'h'=>[52,620], 'angle'=>[-180,180]];
    $out = [];
    foreach ($limits as $key=>[$min,$max]) {
        $n = $data[$key] ?? null;
        if ((!is_int($n) && !is_float($n)) || !is_finite($n) || $n<$min || $n>$max) fail('Position invalide.');
        $out[$key] = round($n,2);
    }
    return $out;
}
function makeItem(array $data): array {
    $type = $data['type'] ?? '';
    if (!in_array($type,['boule','guirlande','étoile','texte'],true)) fail('Type invalide.');
    return ['id'=>bin2hex(random_bytes(12)), 'type'=>$type,'text'=>noteText($data)] + geometry($data,$type) + appearance($data,$type);
}
try {
    $write = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($write) {
        if (explode(';',$_SERVER['CONTENT_TYPE'] ?? '')[0] !== 'application/json') fail('JSON requis.',415);
        $raw = file_get_contents('php://input',false,null,0,8388609);
        if (strlen($raw)>8388608) fail('Requête trop longue.',413);
        $data = json_decode($raw,true);
        if (!is_array($data)) fail('Requête invalide.');
        $action = $data['action'] ?? '';
        if ($action !== 'import' && strlen($raw)>16384) fail('Requête trop longue.',413);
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
    // Older boards used 900 units per side. Persist the conversion on the next write.
    if (!isset($board['side'])) {
        foreach ($board['items'] as &$legacy) {
            $legacy['x']*=2;
            $legacy['y']*=2;
            if ($legacy['type']==='guirlande') {
                $legacy['w']*=2;
                $legacy['h']*=2;
            }
        }
        unset($legacy);
        $board['side']=1800;
    }
    if (!$write) {
        if (($data['since'] ?? '') === (string)$board['revision']) reply(null,204);
        reply($board);
    }
    if ($action === 'add') {
        $board['items'][] = makeItem($data);
    } elseif ($action === 'import') {
        $mode = $data['mode'] ?? '';
        if (!in_array($mode,['append','replace'],true)) fail('Mode d’import invalide.');
        if ($mode === 'replace' && ($data['revision'] ?? null) !== $board['revision']) {
            fail('Le sapin a changé. Vérifie son contenu puis recommence l’import.',409);
        }
        $items = $data['items'] ?? null;
        $side = $data['side'] ?? 1800;
        if (!is_array($items) || !array_is_list($items) || !$items || !in_array($side,[900,1800],true)) {
            fail('Aucun post-it ou format incompatible.');
        }
        // Validate the entire batch before changing the destination. Never reuse source IDs.
        $incoming = [];
        foreach ($items as $i=>$source) {
            if (!is_array($source)) fail('Post-it invalide.');
            if ($side === 900) {
                foreach (['x','y','w','h'] as $k) {
                    if (isset($source[$k]) && (is_float($source[$k]) || is_int($source[$k]))) $source[$k] *= 2;
                }
            }
            // Also accept simple lists with only type and text.
            $source += ['x'=>900+(($i%5)-2)*165,'y'=>360+(intdiv($i,5)%8)*170,
                        'w'=>340,'h'=>97,'angle'=>0];
            $incoming[] = makeItem($source);
        }
        $board['items'] = $mode === 'replace' ? $incoming : array_merge($board['items'],$incoming);
    } elseif ($action !== 'create') {
        $idx = array_search($data['id'] ?? '', array_column($board['items'],'id'),true);
        if ($idx === false) fail('Cet élément a été supprimé.',409);
        $item = &$board['items'][$idx];
        if ($action === 'move') {
            if ($item['locked'] ?? false) fail('Position verrouillée.',409);
            $item = array_replace($item,geometry($data,$item['type']));
        } elseif ($action === 'edit' || $action === 'delete') {
            if ((isset($data['version']) && $data['version'] !== ($item['version'] ?? 0)) || ($data['previous'] ?? null) !== $item['text']) fail('Élément modifié ailleurs. Copie ton brouillon et rouvre-le.',409);
            if ($action === 'edit') $item = array_replace($item,['text'=>noteText($data)],appearance($data,$item['type'],$item));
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
