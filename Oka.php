<?php
/*
 * MD5 Multi-Layer Analyzer - PHP 7.4+
 * MD5 structural diagnostics and optional comparison with labeled history.
 *
 * IMPORTANT: MD5 is a one-way hash. Structural statistics do not reveal
 * dice values or a game's outcome. A real predictor requires the game's
 * documented hash construction, secret seed/nonce rules, and verified data.
 */
session_start();

function esc($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function validHash(string $s): bool { return (bool)preg_match('/^[a-f0-9]{32}$/i', $s); }

function mean(array $a): float { return count($a) ? array_sum($a) / count($a) : 0.0; }
function variance(array $a): float {
    if (count($a) < 2) return 0.0;
    $m = mean($a); $s = 0.0;
    foreach ($a as $v) $s += ($v - $m) ** 2;
    return $s / count($a);
}
function shannon(array $counts, int $total): float {
    if (!$total) return 0.0;
    $h = 0.0;
    foreach ($counts as $n) if ($n > 0) {
        $p = $n / $total; $h -= $p * log($p, 2);
    }
    return $h;
}
function longestRun(array $a): int {
    if (!$a) return 0;
    $best = 1; $cur = 1;
    for ($i=1; $i<count($a); $i++) {
        if ($a[$i] === $a[$i-1]) { $cur++; $best=max($best,$cur); }
        else $cur=1;
    }
    return $best;
}
function hammingHex(string $a, string $b): int {
    $n=0;
    for($i=0;$i<32;$i++) if($a[$i] !== $b[$i]) $n++;
    return $n;
}

function analyzeHash(string $hash): array {
    $hash = strtolower($hash);
    $nibbles = array_map('hexdec', str_split($hash));
    $bytes = [];
    for ($i=0; $i<32; $i+=2) $bytes[] = hexdec(substr($hash,$i,2));

    // Layer 1: nibble and byte distributions
    $hexFreq = array_fill_keys(str_split('0123456789abcdef'), 0);
    foreach (str_split($hash) as $c) $hexFreq[$c]++;
    $byteFreq = array_fill(0,256,0);
    foreach ($bytes as $b) $byteFreq[$b]++;
    $byteEntropy = shannon($byteFreq, count($bytes));
    $nibbleEntropy = shannon(array_values($hexFreq), 32);

    // Layer 2: bit balance and bit-position distribution
    $ones=0; $bitOnes=array_fill(0,8,0); $bitString='';
    foreach ($bytes as $b) {
        for($bit=7;$bit>=0;$bit--) {
            $v=($b>>$bit)&1; $ones += $v; $bitOnes[7-$bit] += $v; $bitString .= (string)$v;
        }
    }
    $zeros=128-$ones;
    $bitTransitions=0;
    for($i=1;$i<strlen($bitString);$i++) if($bitString[$i]!==$bitString[$i-1]) $bitTransitions++;
    $bitRuns=longestRun(str_split($bitString));

    // Layer 3: positional / block analysis
    $blocks=[];
    for($i=0;$i<4;$i++) {
        $part=array_slice($bytes,$i*4,4);
        $blocks[]=['hex'=>substr($hash,$i*8,8),'sum'=>array_sum($part),'mean'=>mean($part),'min'=>min($part),'max'=>max($part)];
    }
    $byteEven=0; $byteOdd=0; $low=0; $high=0;
    foreach($bytes as $b) { if($b%2===0)$byteEven++;else $byteOdd++; if($b<128)$low++;else $high++; }

    // Layer 4: sequential patterns and local dependence diagnostics
    $byteTransitions=0; $byteDeltas=[];
    for($i=1;$i<count($bytes);$i++) {
        if($bytes[$i]!==$bytes[$i-1]) $byteTransitions++;
        $byteDeltas[]=$bytes[$i]-$bytes[$i-1];
    }
    $pairFreq=[];
    for($i=0;$i<31;$i++) {
        $pair=substr($hash,$i,2);
        $pairFreq[$pair]=($pairFreq[$pair]??0)+1;
    }
    $repeatedPairs=count(array_filter($pairFreq,fn($v)=>$v>1));
    $tripleFreq=[];
    for($i=0;$i<30;$i++) {
        $tri=substr($hash,$i,3);
        $tripleFreq[$tri]=($tripleFreq[$tri]??0)+1;
    }
    $repeatedTriples=count(array_filter($tripleFreq,fn($v)=>$v>1));

    // Layer 5: distribution goodness-of-fit indicators (descriptive only)
    $chiNibble=0.0;
    foreach($hexFreq as $count) $chiNibble += (($count-2)**2)/2;
    $chiByte=0.0;
    foreach($byteFreq as $count) $chiByte += (($count-(32/256))**2)/(32/256);

    return [
        'hash'=>$hash,'nibbles'=>$nibbles,'bytes'=>$bytes,
        'hex_freq'=>$hexFreq,'byte_entropy'=>$byteEntropy,'nibble_entropy'=>$nibbleEntropy,
        'ones'=>$ones,'zeros'=>$zeros,'bit_ones'=>$bitOnes,'bit_transitions'=>$bitTransitions,'bit_longest_run'=>$bitRuns,
        'byte_even'=>$byteEven,'byte_odd'=>$byteOdd,'low_bytes'=>$low,'high_bytes'=>$high,
        'byte_mean'=>mean($bytes),'byte_variance'=>variance($bytes),'byte_min'=>min($bytes),'byte_max'=>max($bytes),
        'byte_transitions'=>$byteTransitions,'delta_mean'=>mean($byteDeltas),'blocks'=>$blocks,
        'repeated_pairs'=>$repeatedPairs,'repeated_triples'=>$repeatedTriples,
        'chi_nibble'=>$chiNibble,'chi_byte'=>$chiByte,
        'nibble_sum'=>array_sum($nibbles)
    ];
}

function wilsonInterval(int $success, int $n): array {
    if ($n <= 0) return [0,0];
    $z=1.96; $p=$success/$n; $den=1+($z*$z/$n);
    $center=($p+($z*$z/(2*$n)))/$den;
    $margin=($z*sqrt(($p*(1-$p)+$z*$z/(4*$n))/$n))/$den;
    return [max(0,$center-$margin),min(1,$center+$margin)];
}
function historySummary(array $history): array {
    $n=count($history); $tai=0; $xiu=0;
    foreach($history as $r) { if($r['side']==='TAI')$tai++;else $xiu++; }
    [$lo,$hi]=wilsonInterval($tai,$n);
    return ['n'=>$n,'tai'=>$tai,'xiu'=>$xiu,'tai_rate'=>$n?$tai/$n:0,'xiu_rate'=>$n?$xiu/$n:0,'lo'=>$lo,'hi'=>$hi];
}
function nearestHistory(string $hash, array $history, int $limit=5): array {
    $rows=[];
    foreach($history as $r) {
        $d=hammingHex($hash,$r['hash']);
        $rows[]=['distance'=>$d,'side'=>$r['side'],'hash'=>$r['hash']];
    }
    usort($rows,fn($a,$b)=>$a['distance']<=>$b['distance']);
    return array_slice($rows,0,$limit);
}

if (!isset($_SESSION['md5ml_history'])) $_SESSION['md5ml_history']=[];
$history=&$_SESSION['md5ml_history'];
$error=''; $message=''; $report=null; $hash='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=$_POST['action']??'';
    if($action==='add') {
        $h=strtolower(trim($_POST['history_hash']??'')); $side=strtoupper(trim($_POST['history_side']??''));
        if(!validHash($h)) $error='Mã lịch sử phải có đúng 32 ký tự hex.';
        elseif(!in_array($side,['TAI','XIU'],true)) $error='Chọn kết quả thực tế Tài hoặc Xỉu.';
        else {
            $history[]=['hash'=>$h,'side'=>$side,'at'=>date('Y-m-d H:i:s')];
            if(count($history)>1000) array_shift($history);
            $message='Đã lưu mẫu lịch sử vào session hiện tại.';
        }
    } elseif($action==='clear') {
        $history=[]; $message='Đã xóa toàn bộ mẫu lịch sử trong session.';
    } elseif($action==='analyze') {
        $hash=strtolower(trim($_POST['md5']??''));
        if(!validHash($hash)) $error='Mã MD5 phải có đúng 32 ký tự hex (0–9, a–f).';
        else {
            $features=analyzeHash($hash);
            $stats=historySummary($history);
            $neighbors=nearestHistory($hash,$history);
            $report=['f'=>$features,'s'=>$stats,'neighbors'=>$neighbors];
        }
    }
}
$summary=historySummary($history);
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>MD5 Multi-Layer Analyzer</title>
<style>
:root{--bg:#08111f;--panel:#111e31;--inner:#0a1729;--line:#293e5b;--txt:#edf5ff;--muted:#92a6c2;--cyan:#51d8e8;--green:#38d69d;--red:#ff7188;--gold:#f4c86e}
*{box-sizing:border-box}body{margin:0;padding:20px 12px 34px;background:radial-gradient(ellipse at top,#1b3557 0,#08111f 58%);font-family:system-ui,-apple-system,Segoe UI,sans-serif;color:var(--txt)}
.wrap{max-width:920px;margin:auto}.head{text-align:center;margin:8px 0 22px}.logo{width:62px;height:62px;margin:0 auto 12px;border-radius:19px;display:grid;place-items:center;font-weight:950;background:linear-gradient(135deg,#13a7bd,#6554cc);box-shadow:0 12px 30px #0006}
h1{font-size:clamp(23px,5vw,35px);margin:0 0 6px}.sub{font-size:12px;color:var(--muted);line-height:1.5}
.card{background:linear-gradient(155deg,#15253d,#101a2b);border:1px solid var(--line);border-radius:18px;padding:18px;margin:13px 0;box-shadow:0 14px 38px #0004}
h2{font-size:16px;margin:0 0 13px}.section-tag{color:var(--cyan);font-size:10px;font-weight:900;letter-spacing:1.2px;margin-bottom:5px}
label{display:block;font-size:12px;font-weight:800;margin:10px 0 6px}input,select{width:100%;padding:13px;border:1px solid #354e70;border-radius:11px;background:#081426;color:#fff;font:14px ui-monospace,monospace;outline:none}input:focus,select:focus{border-color:var(--cyan)}
button{width:100%;padding:13px;border:0;border-radius:11px;background:linear-gradient(90deg,#169eb3,#565bd0);color:#fff;font-weight:900;margin-top:9px;cursor:pointer}.secondary{background:#263954;border:1px solid #405878}.danger{background:#482433;border:1px solid #754052}
.notice,.msg,.err{padding:13px;border-radius:12px;font-size:12px;line-height:1.6}.notice{background:#302918;border:1px solid #6a582e;color:#f6dfa1}.msg{background:#12372f;border:1px solid #236c59;color:#aaf3d8;margin-bottom:12px}.err{background:#481f2b;border:1px solid #79384a;color:#ffc2cd;margin-bottom:12px}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.stat{background:var(--inner);border:1px solid var(--line);border-radius:11px;padding:11px;min-width:0}.stat small{display:block;color:var(--muted);font-size:10px;margin-bottom:5px}.stat b{font-size:15px;overflow-wrap:anywhere}
.pill{display:inline-block;border:1px solid var(--line);border-radius:20px;padding:4px 8px;font-size:10px;color:var(--muted);margin:2px}.mono{font-family:ui-monospace,monospace;overflow-wrap:anywhere}.blockgrid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:7px}.block{background:var(--inner);border:1px solid var(--line);border-radius:10px;padding:10px 5px;text-align:center}.block b{display:block;font:13px ui-monospace,monospace}.block small{font-size:10px;color:var(--muted)}
.barline{height:8px;background:#263850;border-radius:20px;overflow:hidden;margin-top:7px}.barline span{display:block;height:100%;background:linear-gradient(90deg,#22a8c1,#42d6a5)}
table{width:100%;border-collapse:collapse;font-size:12px}td,th{padding:9px 6px;border-bottom:1px solid var(--line);text-align:left}th{color:var(--muted);font-size:10px}.scroll{overflow:auto;max-height:260px}.row{display:grid;grid-template-columns:1fr 115px;gap:8px}.muted{color:var(--muted)}.footer{text-align:center;color:#7185a1;font-size:10px;margin-top:17px}
@media(max-width:520px){.card{padding:14px}.blockgrid{grid-template-columns:repeat(2,minmax(0,1fr))}.row{grid-template-columns:1fr 100px}}
</style></head>
<body><main class="wrap">
<header class="head"><div class="logo">MD5 ML</div><h1>MD5 MULTI-LAYER ANALYZER</h1><div class="sub">Phân tích 5 lớp cấu trúc · Thống kê lịch sử · So sánh khoảng cách hash</div></header>

<?php if($message):?><div class="msg"><?=esc($message)?></div><?php endif;?>
<?php if($error):?><div class="err"><?=esc($error)?></div><?php endif;?>

<section class="card">
<div class="section-tag">INPUT / 01</div><h2>Phân tích mã MD5</h2>
<form method="post"><input type="hidden" name="action" value="analyze">
<label for="md5">MÃ MD5 (32 KÝ TỰ HEX)</label>
<input id="md5" name="md5" maxlength="32" value="<?=esc($hash)?>" placeholder="Nhập mã MD5..." autocomplete="off" spellcheck="false">
<button type="submit">CHẠY PHÂN TÍCH 5 LỚP</button></form>
</section>

<?php if($report): $f=$report['f']; $s=$report['s']; ?>
<section class="card">
<div class="section-tag">REPORT / 02</div><h2>Kết quả phân tích cấu trúc</h2>
<div class="stat"><small>MD5 đang phân tích</small><b class="mono"><?=esc($hash)?></b></div>
<p class="sub" style="margin-top:12px">Các chỉ số dưới đây mô tả đặc điểm chuỗi hash, không chuyển thành kết quả Tài/Xỉu.</p>
</section>

<section class="card">
<div class="section-tag">LAYER 1</div><h2>Phân bố ký tự và entropy</h2>
<div class="grid">
<div class="stat"><small>Entropy nibble (tối đa 4 bit)</small><b><?=number_format($f['nibble_entropy'],3)?> bit</b></div>
<div class="stat"><small>Entropy byte (mẫu 16 byte)</small><b><?=number_format($f['byte_entropy'],3)?> bit</b></div>
<div class="stat"><small>Tổng nibble hex</small><b><?=$f['nibble_sum']?></b></div>
<div class="stat"><small>Giá trị byte trung bình</small><b><?=number_format($f['byte_mean'],2)?></b></div>
</div>
<div class="blockgrid" style="margin-top:10px"><?php foreach($f['hex_freq'] as $c=>$n):?><div class="block"><small><?=esc($c)?></small><b><?=$n?> lần</b></div><?php endforeach;?></div>
</section>

<section class="card">
<div class="section-tag">LAYER 2</div><h2>Cân bằng bit và chuỗi nhị phân</h2>
<div class="grid">
<div class="stat"><small>Bit 1 / bit 0</small><b><?=$f['ones']?> / <?=$f['zeros']?></b><div class="barline"><span style="width:<?=$f['ones']/256*100?>%"></span></div></div>
<div class="stat"><small>Tỷ lệ bit 1</small><b><?=number_format($f['ones']/256*100,2)?>%</b></div>
<div class="stat"><small>Số lần chuyển bit 0↔1</small><b><?=$f['bit_transitions']?></b></div>
<div class="stat"><small>Chuỗi bit giống nhau dài nhất</small><b><?=$f['bit_longest_run']?></b></div>
</div>
<div class="blockgrid" style="margin-top:10px"><?php foreach($f['bit_ones'] as $i=>$n):?><div class="block"><small>Vị trí bit <?=$i+1?></small><b><?=$n?> / 16</b></div><?php endforeach;?></div>
</section>

<section class="card">
<div class="section-tag">LAYER 3</div><h2>Phân tích byte và bốn khối</h2>
<div class="grid">
<div class="stat"><small>Byte chẵn / lẻ</small><b><?=$f['byte_even']?> / <?=$f['byte_odd']?></b></div>
<div class="stat"><small>Byte thấp / cao</small><b><?=$f['low_bytes']?> / <?=$f['high_bytes']?></b></div>
<div class="stat"><small>Byte nhỏ nhất / lớn nhất</small><b><?=$f['byte_min']?> / <?=$f['byte_max']?></b></div>
<div class="stat"><small>Phương sai byte</small><b><?=number_format($f['byte_variance'],2)?></b></div>
</div>
<div class="blockgrid" style="margin-top:10px"><?php foreach($f['blocks'] as $i=>$b):?><div class="block"><small>Khối <?=$i+1?> · <?=esc($b['hex'])?></small><b>Tổng <?=$b['sum']?></b><small>TB <?=number_format($b['mean'],1)?></small></div><?php endforeach;?></div>
</section>

<section class="card">
<div class="section-tag">LAYER 4</div><h2>Mẫu lặp và chuyển tiếp</h2>
<div class="grid">
<div class="stat"><small>Chuyển tiếp byte liên tiếp</small><b><?=$f['byte_transitions']?> / 15</b></div>
<div class="stat"><small>Trung bình độ chênh byte</small><b><?=number_format($f['delta_mean'],2)?></b></div>
<div class="stat"><small>Cặp ký tự lặp (loại)</small><b><?=$f['repeated_pairs']?></b></div>
<div class="stat"><small>Bộ ba ký tự lặp (loại)</small><b><?=$f['repeated_triples']?></b></div>
</div>
</section>

<section class="card">
<div class="section-tag">LAYER 5</div><h2>Kiểm tra phân bố tham khảo</h2>
<div class="grid">
<div class="stat"><small>Chi-square nibble (16 nhóm)</small><b><?=number_format($f['chi_nibble'],3)?></b></div>
<div class="stat"><small>Chi-square byte (256 nhóm)</small><b><?=number_format($f['chi_byte'],3)?></b></div>
</div>
<p class="sub" style="margin-top:10px">Với chỉ 16 byte, các kiểm định phân bố byte có công suất rất thấp; không nên diễn giải như bằng chứng dự đoán hoặc xác định tính ngẫu nhiên của game.</p>
</section>

<section class="card">
<div class="section-tag">HISTORY / 06</div><h2>So sánh với mẫu lịch sử đã gắn nhãn</h2>
<div class="grid">
<div class="stat"><small>Tổng mẫu đã lưu</small><b><?=$s['n']?></b></div>
<div class="stat"><small>Tài / Xỉu</small><b><?=$s['tai']?> / <?=$s['xiu']?></b></div>
<div class="stat"><small>Tỷ lệ Tài trong mẫu</small><b><?=number_format($s['tai_rate']*100,1)?>%</b></div>
<div class="stat"><small>Khoảng Wilson 95% cho tỷ lệ Tài</small><b><?=number_format($s['lo']*100,1)?>–<?=number_format($s['hi']*100,1)?>%</b></div>
</div>
<h2 style="margin-top:17px">5 hash gần nhất theo Hamming distance</h2>
<?php if($report['neighbors']):?><div class="scroll"><table><thead><tr><th>Khoảng cách nibble</th><th>Mã tham chiếu</th><th>Kết quả đã biết</th></tr></thead><tbody>
<?php foreach($report['neighbors'] as $nr):?><tr><td><?=($nr['distance'])?> / 32</td><td class="mono"><?=esc(substr($nr['hash'],0,12))?>…</td><td style="color:<?=$nr['side']==='TAI'?'var(--green)':'var(--red)'?>"><?=esc($nr['side'])?></td></tr><?php endforeach;?>
</tbody></table></div><?php else:?><p class="sub">Chưa có mẫu lịch sử.</p><?php endif;?>
<p class="sub" style="margin-top:10px">Hash gần nhau về ký tự không có nghĩa kết quả game gần nhau. MD5 được thiết kế để thay đổi mạnh khi đầu vào thay đổi.</p>
</section>
<?php endif; ?>

<section class="card">
<div class="section-tag">DATASET / 07</div><h2>Thêm mẫu MD5 có kết quả xác minh</h2>
<p class="sub">Chỉ thêm dữ liệu từ phiên đã kết thúc và đã biết kết quả thật. Mẫu hiện lưu trong session, không phải kho dữ liệu bền vững.</p>
<form method="post"><input type="hidden" name="action" value="add">
<label>MÃ MD5 CỦA PHIÊN</label><input name="history_hash" maxlength="32" placeholder="32 ký tự hex" autocomplete="off">
<div class="row"><div><label>KẾT QUẢ THỰC TẾ</label><select name="history_side"><option value="TAI">TÀI</option><option value="XIU">XỈU</option></select></div><div style="align-self:end"><button type="submit">LƯU MẪU</button></div></div></form>
<div class="grid" style="margin-top:12px">
<div class="stat"><small>Mẫu đang lưu</small><b><?=$summary['n']?></b></div><div class="stat"><small>Tài / Xỉu</small><b><?=$summary['tai']?> / <?=$summary['xiu']?></b></div>
</div>
<?php if($history):?><div class="scroll" style="margin-top:12px"><table><thead><tr><th>#</th><th>MD5</th><th>Kết quả</th><th>Thời gian</th></tr></thead><tbody>
<?php foreach(array_reverse($history) as $i=>$r):?><tr><td><?=$summary['n']-$i?></td><td class="mono"><?=esc(substr($r['hash'],0,12))?>…</td><td><?=esc($r['side'])?></td><td><?=esc($r['at'])?></td></tr><?php endforeach;?>
</tbody></table></div><form method="post" onsubmit="return confirm('Xóa toàn bộ lịch sử?')"><input type="hidden" name="action" value="clear"><button class="danger" type="submit">XÓA LỊCH SỬ</button></form><?php endif;?>
</section>

<div class="notice"><b>Giới hạn kỹ thuật:</b> Không tồn tại thuật toán phổ quát có thể đọc kết quả Tài/Xỉu từ riêng chuỗi MD5. Các lớp trên chỉ đo đặc điểm thống kê của hash, không giải mã seed, xúc xắc hay kết quả. Muốn nghiên cứu dự đoán có cơ sở cần đặc tả cách game tạo hash (bao gồm seed/nonce/secret nếu có) và bộ dữ liệu đủ lớn gồm hash cùng kết quả đã xác minh. Không có cơ sở để cam kết tỷ lệ thắng.</div>
<div class="footer">MD5 Multi-Layer Analyzer · PHP 7.4+ · Single-file · No external libraries</div>
</main></body></html>
