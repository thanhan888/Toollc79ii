<?php
/*
 * Tài/Xỉu hash analyzer
 * Nhận MD5 32 ký tự hoặc SHA-256 64 ký tự.
 * Thuật toán bên dưới là heuristic thống kê trên chuỗi hash, không giải mã
 * được kết quả game và không tạo ra xác suất thắng đã được kiểm chứng.
 */
function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function analyzeHash(string $hex): array {
    $bytes = array_values(unpack('C*', hex2bin($hex)));
    $n = count($bytes);
    $bits = [];
    foreach ($bytes as $b) {
        for ($k = 7; $k >= 0; $k--) $bits[] = ($b >> $k) & 1;
    }
    $bitCount = count($bits);
    $ones = array_sum($bits);
    $bitBalance = ($ones / $bitCount) - 0.5;

    $sum = array_sum($bytes);
    $mean = $sum / $n;
    $variance = 0.0;
    foreach ($bytes as $b) $variance += ($b - $mean) ** 2;
    $stdDev = sqrt($variance / $n);
    $minByte = min($bytes); $maxByte = max($bytes);

    $up = $down = $same = 0; $deltaSum = 0; $xorBits = 0;
    $bitFlips = 0;
    for ($i = 1; $i < $n; $i++) {
        if ($bytes[$i] > $bytes[$i-1]) $up++;
        elseif ($bytes[$i] < $bytes[$i-1]) $down++;
        else $same++;
        $deltaSum += abs($bytes[$i] - $bytes[$i-1]);
        $xor = $bytes[$i] ^ $bytes[$i-1];
        $xorBits += substr_count(decbin($xor), '1');
    }
    for ($i = 1; $i < $bitCount; $i++) if ($bits[$i] !== $bits[$i-1]) $bitFlips++;
    $transitionBias = ($up - $down) / max(1, $n - 1);
    $avgDelta = $deltaSum / max(1, $n - 1);
    $avgXorBits = $xorBits / max(1, $n - 1);

    $even = 0; $freq = array_fill(0, 16, 0); $byteFreq = array_fill(0, 256, 0);
    foreach ($bytes as $b) {
        if (($b & 1) === 0) $even++;
        $freq[$b & 15]++; $freq[($b >> 4) & 15]++; $byteFreq[$b]++;
    }
    $parityBias = ($even / $n) - 0.5;
    $entropy = 0.0; $totalNib = $n * 2;
    foreach ($freq as $c) if ($c) { $q=$c/$totalNib; $entropy -= $q*log($q,2); }
    $entropyNorm = $entropy / 4.0;
    $uniqueRatio = count(array_filter($byteFreq)) / $n;
    $chiSquare = 0.0;
    foreach ($freq as $c) $chiSquare += (($c - $totalNib/16) ** 2) / ($totalNib/16);

    // Tương quan byte theo độ trễ 1 và 2.
    $corr = function(int $lag) use ($bytes, $n, $mean, $stdDev): float {
        if ($n <= $lag || $stdDev < 1e-9) return 0.0;
        $cov=0.0; for($i=$lag;$i<$n;$i++) $cov += ($bytes[$i]-$mean)*($bytes[$i-$lag]-$mean);
        return $cov / (($n-$lag)*$stdDev*$stdDev);
    };
    $corr1=$corr(1); $corr2=$corr(2);

    // Độ dài chuỗi bit liên tiếp và số lần đổi bit.
    $runs=1; for($i=1;$i<$bitCount;$i++) if($bits[$i]!==$bits[$i-1]) $runs++;
    $runRatio=$runs/$bitCount;

    // Chia hash thành 4 khối, đo chênh lệch trung bình giữa các khối.
    $blockMeans=[]; $blockSize=(int)ceil($n/4);
    for($b=0;$b<4;$b++){ $part=array_slice($bytes,$b*$blockSize,$blockSize); if($part) $blockMeans[]=array_sum($part)/count($part); }
    $blockSpread=$blockMeans ? max($blockMeans)-min($blockMeans) : 0.0;

    // Tần suất byte 0x00/0xFF và mật độ byte cao.
    $zeroCount=$byteFreq[0]; $ffCount=$byteFreq[255]; $highCount=0;
    foreach($bytes as $b) if($b>=128) $highCount++;
    $highRatio=$highCount/$n;

    // Các đặc trưng được chuẩn hóa thành tín hiệu mô tả, không phải xác suất game.
    $features = [
        'Cân bằng bit 0/1' => $bitBalance * 2,
        'Xu hướng byte tăng/giảm' => $transitionBias,
        'Tỷ lệ chẵn/lẻ' => $parityBias * 2,
        'Entropy nibble' => ($entropyNorm-0.5)*2,
        'Độ đa dạng byte' => ($uniqueRatio-0.5)*2,
        'Độ phân tán byte' => ($stdDev-70)/70,
        'Khoảng cách byte kề' => ($avgDelta-80)/80,
        'Mật độ bit đổi trạng thái' => (($bitFlips/max(1,$bitCount-1))-0.5)*2,
        'Tương quan trễ 1' => $corr1,
        'Tương quan trễ 2' => $corr2,
        'Mật độ bit XOR' => ($avgXorBits-4)/4,
        'Độ phân tán 4 khối' => ($blockSpread-80)/80,
        'Tỷ lệ byte cao/thấp' => ($highRatio-0.5)*2,
        'Mật độ chuỗi bit' => ($runRatio-0.5)*2,
        'Độ lệch tần suất nibble' => (min(1.0,$chiSquare/40)-0.5)*2
    ];
    $weights=[0.12,0.09,0.07,0.08,0.06,0.06,0.06,0.08,0.06,0.04,0.07,0.05,0.05,0.05,0.06];
    // Tổng hợp điểm các lớp, sau đó cân bằng bằng phép so sánh hai nửa hash.
    // Không dùng ngưỡng dương cố định vì các đặc trưng thống kê có thể lệch nền.
    $layerSignal=0.0; $i=0;
    foreach($features as $value) { $layerSignal += max(-1.0,min(1.0,$value))*$weights[$i++]; }

    $half=(int)($n/2);
    $left=array_slice($bytes,0,$half);
    $right=array_slice($bytes,$half);
    $leftMean=array_sum($left)/max(1,count($left));
    $rightMean=array_sum($right)/max(1,count($right));
    $halfContrast=($leftMean-$rightMean)/255.0;

    // Tín hiệu đối xứng: đổi vị trí hai nửa sẽ đảo chiều phần tương phản.
    // Thành phần nhiều lớp chỉ tinh chỉnh nhẹ, tránh luôn nghiêng về một cửa.
    $decisionSignal=$halfContrast*0.85 + max(-1.0,min(1.0,$layerSignal))*0.15;
    if (abs($decisionSignal) < 0.000001) {
        $decisionSignal = (hexdec(substr($hex,-1)) % 2 === 0) ? 0.000001 : -0.000001;
    }
    $side=$decisionSignal>0?'TÀI':'XỈU';
    $strength=min(1.0,abs($decisionSignal));
    $percent=max(55,min(90,(int)round(55+35*$strength)));

    $layers = [
        ['name'=>'Bit 0/1','value'=>sprintf('%d/%d',$ones,$bitCount)],
        ['name'=>'Byte trung bình','value'=>number_format($mean,1)],
        ['name'=>'Độ lệch chuẩn','value'=>number_format($stdDev,1)],
        ['name'=>'Tăng / giảm / bằng','value'=>"$up / $down / $same"],
        ['name'=>'Chẵn / lẻ','value'=>sprintf('%d / %d',$even,$n-$even)],
        ['name'=>'Entropy nibble','value'=>number_format($entropy,3).'/4'],
        ['name'=>'Byte duy nhất','value'=>count(array_filter($byteFreq)).'/'.$n],
        ['name'=>'Chi-square nibble','value'=>number_format($chiSquare,2)],
        ['name'=>'Tương quan trễ 1/2','value'=>number_format($corr1,3).' / '.number_format($corr2,3)],
        ['name'=>'Bit đổi trạng thái','value'=>number_format($bitFlips/max(1,$bitCount-1)*100,1).'%'],
        ['name'=>'XOR trung bình','value'=>number_format($avgXorBits,2).'/8'],
        ['name'=>'Chênh lệch 4 khối','value'=>number_format($blockSpread,1)],
        ['name'=>'Byte 00 / FF','value'=>"$zeroCount / $ffCount"],
        ['name'=>'Byte >= 128','value'=>number_format($highRatio*100,1).'%'],
        ['name'=>'Chuỗi bit liên tiếp','value'=>number_format($runRatio*100,1).'%'],
        ['name'=>'Trung bình nửa trái / phải','value'=>number_format($leftMean,1).' / '.number_format($rightMean,1)],
        ['name'=>'Độ tương phản hai nửa','value'=>number_format($halfContrast,4)]
    ];
    return ['side'=>$side,'percent'=>$percent,'type'=>strlen($hex)===32?'MD5 · 32 ký tự':'SHA-256 · 64 ký tự','layers'=>$layers];
}

$hash = '';
$error = '';
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hash = strtolower(trim($_POST['hash'] ?? ''));
    if (!preg_match('/^(?:[a-f0-9]{32}|[a-f0-9]{64})$/', $hash)) {
        $error = 'Mã không hợp lệ. Hãy nhập đúng 32 hoặc 64 ký tự gồm 0–9 và a–f.';
    } else {
        $result = analyzeHash($hash);
    }
}
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Phân tích Tài Xỉu</title>
<style>
*{box-sizing:border-box}
:root{color-scheme:dark}
body{margin:0;min-height:100vh;padding:24px 15px;display:flex;align-items:center;justify-content:center;background:radial-gradient(ellipse at 15% 10%,#173d63 0,transparent 38%),radial-gradient(ellipse at 90% 85%,#30245d 0,transparent 35%),#070d19;font-family:Inter,Arial,sans-serif;color:#f4f7ff}
main{width:100%;max-width:470px}
.head{text-align:center;margin-bottom:22px}
.logo{width:54px;height:54px;margin:0 auto 13px;display:grid;place-items:center;border:1px solid #4779a7;border-radius:17px;background:linear-gradient(145deg,#123b59,#25265a);color:#7deaff;font-weight:900;letter-spacing:1px;box-shadow:0 8px 30px #00c8ff22}
h1{font-size:23px;line-height:1.2;margin:0 0 8px;letter-spacing:1px}
.sub{color:#9aabc5;font-size:13px;margin:0;line-height:1.5}
.panel{background:linear-gradient(155deg,#111f35f2,#0c1729f5);border:1px solid #263d5c;border-radius:22px;padding:21px;box-shadow:0 22px 65px #0008}
.section{font-size:10px;font-weight:800;letter-spacing:1.7px;color:#68d9ed;margin-bottom:9px}
label{display:block;font-size:12px;font-weight:800;letter-spacing:.7px;margin:0 0 10px;color:#dce8fa}
.input-wrap{position:relative}
input{width:100%;padding:16px 14px;border-radius:13px;border:1px solid #344f70;background:#071322;color:#fff;font:14px/1.5 ui-monospace,monospace;outline:none;transition:.2s}
input:focus{border-color:#49d8ec;box-shadow:0 0 0 3px #35cce51c}
.actions{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:10px}
button{border:0;border-radius:12px;padding:14px 12px;font-size:13px;font-weight:800;cursor:pointer;transition:transform .15s,filter .15s}
button:active{transform:scale(.98)}
.primary{width:100%;margin-top:12px;background:linear-gradient(100deg,#08b7c9,#5968e8);color:white;box-shadow:0 8px 24px #287ce344}
.secondary{background:#172a43;border:1px solid #304a69;color:#c7d7ec}
.error{margin-top:14px;padding:12px;border-radius:12px;background:#482431;color:#ffc5d0;font-size:13px;line-height:1.5}
.result{margin-top:18px;text-align:center;padding:21px 15px;border-radius:17px;background:linear-gradient(145deg,#0b1b2e,#101d32);border:1px solid #2c4d6b}
.tag{font-size:11px;color:#9eb2cc;letter-spacing:.6px}
.side{font-size:44px;font-weight:900;letter-spacing:1px;margin:9px 0 4px}
.tai{color:#ffc36b;text-shadow:0 0 24px #ffb64a35}.xiu{color:#68dff3;text-shadow:0 0 24px #39d5ef35}
.percent{font-size:32px;font-weight:900;color:#7de5b9;margin:8px 0 3px}
.percent-caption{font-size:10px;color:#91a7c2;letter-spacing:1px}
.hash{margin-top:15px;padding-top:13px;border-top:1px solid #263b55;word-break:break-all;color:#91a9c5;font:11px/1.6 ui-monospace,monospace}
.layer-title{margin-top:18px;padding-top:15px;border-top:1px solid #263b55;text-align:left;color:#68d9ed;font-size:10px;font-weight:900;letter-spacing:1.3px}
.layer-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px;text-align:left}
.layer-item{padding:9px 10px;border:1px solid #263d58;border-radius:10px;background:#091728;min-width:0}
.layer-item span{display:block;color:#8fa5c1;font-size:10px;line-height:1.35}
.layer-item b{display:block;margin-top:4px;color:#e1edff;font:700 12px ui-monospace,monospace;overflow-wrap:anywhere}
@media(max-width:350px){.layer-grid{grid-template-columns:1fr}}
@media(max-width:380px){.panel{padding:17px}h1{font-size:21px}.side{font-size:39px}}
</style>
</head>
<body>
<main>
    <header class="head">
        <div class="logo">TX</div>
        <h1>PHÂN TÍCH TÀI / XỈU</h1>
        <p class="sub">Phân tích mã MD5 32 ký tự hoặc SHA-256 64 ký tự</p>
    </header>
    <section class="panel">
        <div class="section">INPUT / HASH ANALYZER</div>
        <form method="post" autocomplete="off">
            <label for="hash">MÃ MD5 / SHA-256</label>
            <input id="hash" name="hash" value="<?=esc($hash)?>" maxlength="64"
                   placeholder="Dán mã hash tại đây..." autocomplete="off"
                   autocapitalize="off" spellcheck="false" required>
            <div class="actions">
                <button class="secondary" type="button" id="pasteBtn">DÁN MÃ</button>
                <button class="secondary" type="button" id="clearBtn">XÓA</button>
            </div>
            <button class="primary" type="submit">PHÂN TÍCH NGAY</button>
        </form>
        <?php if ($error): ?><div class="error"><?=esc($error)?></div><?php endif; ?>
        <?php if ($result): ?>
        <div class="result">
            <div class="tag"><?=esc($result['type'])?></div>
            <div class="side <?=$result['side']==='TÀI'?'tai':'xiu'?>"><?=esc($result['side'])?></div>
            <div class="percent"><?=esc($result['percent'])?>%</div>
            <div class="percent-caption">ĐIỂM TÍN HIỆU THAM KHẢO</div>
            <div class="hash"><?=esc($hash)?></div>
            <div class="layer-title">17 LỚP PHÂN TÍCH THỐNG KÊ</div>
            <div class="layer-grid">
                <?php foreach ($result['layers'] as $layer): ?>
                <div class="layer-item"><span><?=esc($layer['name'])?></span><b><?=esc($layer['value'])?></b></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </section>
</main>
<script>
const hashInput = document.getElementById('hash');
document.getElementById('clearBtn').addEventListener('click', () => {
    hashInput.value = '';
    hashInput.focus();
});
document.getElementById('pasteBtn').addEventListener('click', async () => {
    try {
        hashInput.value = await navigator.clipboard.readText();
        hashInput.focus();
    } catch (e) {
        hashInput.focus();
        hashInput.select();
        alert('Không thể tự dán. Hãy nhấn giữ ô nhập và chọn Dán.');
    }
});
</script>
</body>
</html>
