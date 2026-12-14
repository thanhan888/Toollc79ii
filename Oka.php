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
body{margin:0;min-height:100vh;padding:20px 14px;display:flex;align-items:center;justify-content:center;background:linear-gradient(145deg,#071321,#172d49);font-family:Arial,sans-serif;color:#f5f8fc}
main{width:100%;max-width:440px}
h1{text-align:center;font-size:24px;margin:0 0 7px;letter-spacing:.5px}
.sub{text-align:center;color:#a9bad0;font-size:13px;margin:0 0 22px}
.panel{background:#102239;border:1px solid #2c4b69;border-radius:18px;padding:20px;box-shadow:0 18px 50px #0005}
label{display:block;font-size:13px;font-weight:bold;margin-bottom:9px}
input{width:100%;padding:15px 13px;border-radius:11px;border:1px solid #42617f;background:#081727;color:#fff;font:14px monospace;outline:none}
input:focus{border-color:#48d6e5}
button{width:100%;border:0;border-radius:11px;padding:15px;margin-top:13px;background:linear-gradient(90deg,#08a9bc,#5265db);color:#fff;font-size:15px;font-weight:bold;cursor:pointer}
.error{margin-top:14px;padding:12px;border-radius:10px;background:#482431;color:#ffc5d0;font-size:13px}
.result{margin-top:18px;text-align:center;padding:20px 14px;border-radius:14px;background:#0a192a;border:1px solid #31506d}
.tag{font-size:12px;color:#a9bad0}
.side{font-size:42px;font-weight:900;margin:9px 0}
.tai{color:#ffbd62}.xiu{color:#61d6ef}
.percent{font-size:31px;font-weight:800;color:#72e0b4}
.hash{margin-top:14px;word-break:break-all;color:#9db2ca;font:11px monospace;line-height:1.6}
.note{margin:14px 3px 0;color:#9fb1c7;font-size:11px;line-height:1.5;text-align:center}
</style>
</head>
<body>
<main>
    <h1>PHÂN TÍCH TÀI / XỈU</h1>
    <p class="sub">Nhập mã MD5 32 ký tự hoặc SHA-256 64 ký tự</p>
    <section class="panel">
        <form method="post">
            <label for="hash">MÃ MD5 / SHA-256</label>
            <input id="hash" name="hash" value="<?=esc($hash)?>" maxlength="64"
                   placeholder="Nhập mã 32 hoặc 64 ký tự..." autocomplete="off"
                   autocapitalize="off" spellcheck="false" required>
            <button type="submit">PHÂN TÍCH</button>
        </form>
        <?php if ($error): ?><div class="error"><?=esc($error)?></div><?php endif; ?>
        <?php if ($result): ?>
        <div class="result">
            <div class="tag"><?=esc($result['type'])?></div>
            <div class="side <?=$result['side']==='TÀI'?'tai':'xiu'?>"><?=esc($result['side'])?></div>
            <div class="percent"><?=esc($result['percent'])?>%</div>
            <div class="tag">Điểm tín hiệu thuật toán</div>
            <div class="hash"><?=esc($hash)?></div>
        </div>
        <?php endif; ?>
    </section>
    <p class="note">Kết quả và phần trăm là điểm heuristic từ đặc trưng chuỗi hash, không phải xác suất thắng. Không thể suy ra Tài/Xỉu đáng tin cậy chỉ từ MD5/SHA-256 nếu chưa biết cách game tạo mã và chưa kiểm chứng bằng dữ liệu thực tế.</p>
</main>
</body>
</html>
