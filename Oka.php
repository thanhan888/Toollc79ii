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

    // Lớp 1: phân bố bit 1/0.
    $ones = 0;
    foreach ($bytes as $b) {
        $ones += substr_count(str_pad(decbin($b), 8, '0', STR_PAD_LEFT), '1');
    }
    $totalBits = $n * 8;
    $bitBalance = ($ones / $totalBits) - 0.5;

    // Lớp 2: tổng byte và độ lệch quanh trung bình.
    $sum = array_sum($bytes);
    $mean = $sum / $n;
    $variance = 0.0;
    foreach ($bytes as $b) $variance += ($b - $mean) ** 2;
    $stdDev = sqrt($variance / $n);

    // Lớp 3: chuyển tiếp giữa các byte liền kề.
    $up = 0; $down = 0; $same = 0;
    for ($i = 1; $i < $n; $i++) {
        if ($bytes[$i] > $bytes[$i - 1]) $up++;
        elseif ($bytes[$i] < $bytes[$i - 1]) $down++;
        else $same++;
    }
    $transitionBias = ($up - $down) / max(1, $n - 1);

    // Lớp 4: phân bố chẵn/lẻ và nibble thấp/cao.
    $even = 0;
    $nibbleCounts = array_fill(0, 16, 0);
    foreach ($bytes as $b) {
        if (($b & 1) === 0) $even++;
        $nibbleCounts[$b & 0x0F]++;
        $nibbleCounts[($b >> 4) & 0x0F]++;
    }
    $parityBias = ($even / $n) - 0.5;

    // Lớp 5: entropy Shannon của 16 giá trị nibble.
    $entropy = 0.0;
    $nibblesTotal = $n * 2;
    foreach ($nibbleCounts as $count) {
        if ($count > 0) {
            $p = $count / $nibblesTotal;
            $entropy -= $p * log($p, 2);
        }
    }
    $entropyNorm = $entropy / 4.0; // 0..1

    // Lớp 6: độ lặp và độ thay đổi giữa các byte.
    $unique = count(array_unique($bytes));
    $uniqueRatio = $unique / $n;
    $avgDelta = 0.0;
    for ($i = 1; $i < $n; $i++) $avgDelta += abs($bytes[$i] - $bytes[$i - 1]);
    $avgDelta /= max(1, $n - 1);

    // Tổng hợp tín hiệu heuristic đã chuẩn hóa, không phải mô hình dự đoán game.
    $signal =
        0.24 * ($bitBalance * 2.0) +
        0.18 * ($transitionBias) +
        0.16 * ($parityBias * 2.0) +
        0.14 * (($entropyNorm - 0.5) * 2.0) +
        0.12 * (($uniqueRatio - 0.5) * 2.0) +
        0.10 * (($stdDev - 70.0) / 70.0) +
        0.06 * (($avgDelta - 80.0) / 80.0);

    // Một giá trị phụ thuộc toàn bộ hash giúp phân biệt các trường hợp sát ngưỡng.
    $fold = 0;
    foreach ($bytes as $i => $b) $fold = ($fold + (($i + 1) * $b)) % 1000003;
    $signal += (($fold % 2001) - 1000) / 100000.0;

    $side = $signal >= 0 ? 'TÀI' : 'XỈU';
    $strength = min(1.0, abs($signal) / 0.75);
    $percent = (int) round(55 + 35 * $strength);
    $percent = max(55, min(90, $percent));

    return [
        'side' => $side,
        'percent' => $percent,
        'type' => strlen($hex) === 32 ? 'MD5 · 32 ký tự' : 'SHA-256 · 64 ký tự'
    ];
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
