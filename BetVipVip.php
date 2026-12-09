<?php
/*
 * BETVIP - Floating result alerts for Tai Xiu MD5 and Hu.
 * PHP 7.4+ with cURL. API requests run server-side.
 */
declare(strict_types=1);

const API_MD5 = 'https://wtxmd52.macminim6.online/v1/txmd5/lite-sessions?cp=R&cl=R&pf=web&at=f57dd12f33f0d746e78a49294055f77d';
const API_HU  = 'https://wtx.macminim6.online/v1/tx/lite-sessions?cp=R&cl=R&pf=web&at=f57dd12f33f0d746e78a49294055f77d';

function apiGet(string $url): array {
    if (!function_exists('curl_init')) return ['ok'=>false, 'error'=>'Máy chủ chưa bật PHP cURL.'];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true,
        CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>15,
        CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_HTTPHEADER=>['Accept: application/json','User-Agent: Mozilla/5.0']
    ]);
    $body=curl_exec($ch); $err=curl_error($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body===false) return ['ok'=>false,'error'=>'Lỗi kết nối API: '.$err];
    $json=json_decode($body,true);
    if (!is_array($json)) return ['ok'=>false,'error'=>'API không trả JSON hợp lệ (HTTP '.$status.').','raw'=>substr((string)$body,0,3000)];
    if ($status<200 || $status>=300) return ['ok'=>false,'error'=>'API trả HTTP '.$status,'raw'=>$json];
    return ['ok'=>true,'data'=>$json];
}
function isListArray(array $a): bool {
    if ($a===[]) return true;
    return array_keys($a)===range(0,count($a)-1);
}
function locateRows($node,int $depth=0): array {
    if ($depth>10 || !is_array($node)) return [];
    $best=[];
    if (isListArray($node) && isset($node[0]) && is_array($node[0])) return $node;
    foreach (['data','list','rows','records','sessions','result','items','history','games'] as $k) {
        if (isset($node[$k]) && is_array($node[$k])) {
            $candidate=isListArray($node[$k]) ? $node[$k] : locateRows($node[$k],$depth+1);
            if (count($candidate)>count($best)) $best=$candidate;
        }
    }
    foreach ($node as $v) if (is_array($v)) {
        $candidate=locateRows($v,$depth+1);
        if (count($candidate)>count($best)) $best=$candidate;
    }
    return $best;
}
function firstValue(array $r,array $keys) {
    foreach ($keys as $k) if (isset($r[$k]) && $r[$k]!=='' && $r[$k]!==[]) return $r[$k];
    return null;
}
function scalarText($v): string {
    if (is_scalar($v)) return (string)$v;
    if (is_array($v)) return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '';
    return '';
}
function normalizeApi(array $json): array {
    $rows=locateRows($json); $out=[];
    foreach (array_slice($rows,0,60) as $r) {
        if (!is_array($r)) continue;
        $issue=firstValue($r,['issue','issueId','period','periodNo','round','roundId','session','sessionId','gameId','id','no','qihao']);
        $dice=firstValue($r,['dice','dices','shaizi','shaiZi','resultDice','openCode','code','detail']);
        $sum=firstValue($r,['sum','total','point','points','totalPoint','resultSum','total_score']);
        $side=firstValue($r,['bigSmall','big_small','taiXiu','tai_xiu','tx','side','result','outcome','resultName','name']);
        if (is_array($dice)) {
            $nums=[];
            foreach ($dice as $n) if (is_numeric($n) && (int)$n>=1 && (int)$n<=6) $nums[]=(int)$n;
            if (count($nums)>=3) { $dice=array_slice($nums,0,3); if ($sum===null) $sum=array_sum($dice); }
        }
        if ($side===null && is_numeric($sum)) $side=((float)$sum>=11)?'TÀI':'XỈU';
        // Some APIs nest outcome fields one level deeper.
        if (is_array($side)) $side=firstValue($side,['name','value','type','result']) ?? scalarText($side);
        $out[]=[
            'issue'=>scalarText($issue),
            'side'=>scalarText($side),
            'sum'=>scalarText($sum),
            'dice'=>scalarText($dice),
            'raw'=>$r
        ];
    }
    return ['rows'=>$out,'raw'=>$json];
}
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    $type=($_GET['api']==='hu')?'hu':'md5';
    $res=apiGet($type==='md5'?API_MD5:API_HU);
    if (!$res['ok']) { http_response_code(502); echo json_encode($res,JSON_UNESCAPED_UNICODE); exit; }
    echo json_encode(['ok'=>true]+normalizeApi($res['data']),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>BETVIP - Báo kết quả Tài Xỉu</title>
<style>
:root{color-scheme:dark;--bg:#080b14;--panel:#141c2d;--line:#2a3852;--muted:#aab5c8}
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 50% 0,#25334c 0,#080b14 58%);color:#f7f8fb;font:15px system-ui,-apple-system,Arial}
.page{max-width:900px;margin:auto;padding:28px 16px}.hero{text-align:center;padding:26px 12px}.brand{color:#f2cf78;font-size:12px;letter-spacing:4px;font-weight:900}.hero h1{font-size:28px;margin:9px 0}.hero p{color:var(--muted);margin:0}
.launch{display:inline-flex;align-items:center;gap:9px;margin-top:18px;padding:13px 20px;border-radius:13px;background:linear-gradient(135deg,#e6b94f,#8e5b16);color:#1b1407;text-decoration:none;font-weight:900;box-shadow:0 7px 24px #d69b3140}
.card{background:linear-gradient(145deg,#18243a,#101827);border:1px solid var(--line);border-radius:17px;padding:17px;margin:15px 0}
.card h2{font-size:16px;margin:0 0 8px}.muted{color:var(--muted);font-size:13px;line-height:1.55}
.stats{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}.stat{background:#0c1422;border:1px solid var(--line);padding:15px;border-radius:13px}.stat b{display:block;font-size:23px;margin-top:5px}
.floater{position:fixed;z-index:20;top:14%;left:12px;width:246px;border-radius:22px;padding:12px 13px 13px;box-shadow:0 12px 32px #0009;border:2px solid #fff;transition:transform .2s,opacity .2s}
.floater.md5{background:linear-gradient(125deg,#ff7a00,#e91d20 70%,#a90025)}.floater.hu{top:calc(14% + 135px);background:linear-gradient(125deg,#00a8e8,#0756bb 75%,#073b91)}
.fhead{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}.fname{font-weight:950;font-size:14px;letter-spacing:.8px;text-shadow:0 1px 3px #0006}.close{border:0;background:transparent;color:white;font-size:25px;line-height:20px;padding:0 2px;cursor:pointer}
.sides{display:grid;grid-template-columns:1fr 1fr;gap:8px;text-align:center}.side{border:1px solid #ffffffa8;border-radius:13px;background:#ffffff12;padding:7px 4px}.side label{display:block;font-size:16px;font-weight:800}.lamp{display:block;width:38px;height:38px;border:3px solid #fff;border-radius:50%;margin:5px auto 0;background:#ffffff12;box-shadow:inset 0 0 8px #0004}.lamp.active{background:#fff;box-shadow:0 0 17px #fff, inset 0 0 8px #aaa}
.issue{font-size:12px;text-align:center;margin-top:9px;font-weight:800;overflow-wrap:anywhere}.outcome{text-align:center;font-size:12px;font-weight:800;margin-top:4px;min-height:17px}
.bubble{position:fixed;z-index:21;left:12px;width:48px;height:48px;border:2px solid white;border-radius:50%;color:white;font-weight:900;box-shadow:0 5px 16px #0009;cursor:pointer;display:none}.bubble.md5{top:14%;background:#ed3022}.bubble.hu{top:calc(14% + 58px);background:#087bc7}
.floater.flash{animation:flash .75s ease-in-out 3}@keyframes flash{0%,100%{filter:brightness(1)}50%{filter:brightness(1.8);box-shadow:0 0 25px #fff,0 0 45px currentColor}}
.footer{font-size:11px;color:#8592a8;text-align:center;line-height:1.6;margin:20px 4px}

.gamebox{background:#101827;border:1px solid var(--line);border-radius:17px;overflow:hidden;margin:12px 0 16px;box-shadow:0 12px 35px #0006}
.gamebar{display:flex;align-items:center;justify-content:space-between;padding:11px 14px;background:#17243a}
.gamebar a{color:#f2cf78;text-decoration:none;font-size:12px;font-weight:800}
#gameframe{display:block;width:100%;height:74vh;min-height:460px;border:0;background:#080b14}
.gamehint{padding:8px 12px;font-size:11px}
.compactstatus{display:flex;flex-direction:column;gap:7px;padding:12px 15px}
.floater{width:192px;padding:9px 11px;border-radius:15px}
.floater.md5{top:12%;left:10px}.floater.hu{top:calc(12% + 83px);left:10px}
.fhead{margin-bottom:4px}.fname{font-size:12px}.close{font-size:22px}
.miniresult{display:flex;flex-direction:column;gap:2px}.miniresult b{font-size:18px;line-height:1.2}.miniresult span{font-size:10px;opacity:.92;overflow-wrap:anywhere}
.bubble{width:43px;height:43px;left:10px}.bubble.md5{top:12%}.bubble.hu{top:calc(12% + 52px)}
@media(max-width:560px){.page{padding:18px 12px}.hero h1{font-size:23px}.floater{left:8px;width:176px;padding:8px 9px}.floater.md5{top:11%}.floater.hu{top:calc(11% + 76px)}.bubble{left:8px}.bubble.md5{top:11%}.bubble.hu{top:calc(11% + 48px)}#gameframe{height:72vh;min-height:420px}}
</style>
</head>
<body>
<div class="page">
 <header class="hero"><div class="brand">BETVIP • LIVE ALERT</div><h1>BETVIP TÀI XỈU</h1><p>Game và bảng báo kết quả trong cùng một màn hình.</p></header>
 <section class="gamebox">
  <div class="gamebar"><b>🎮 GAME BETVIP</b><a href="https://game.betvip.fit" target="_blank" rel="noopener noreferrer">Mở tab riêng ↗</a></div>
  <iframe id="gameframe" src="https://game.betvip.fit" title="Game Betvip" loading="eager" allow="fullscreen; autoplay" referrerpolicy="strict-origin-when-cross-origin"></iframe>
  <div class="muted gamehint" id="framehint">Nếu game không hiển thị do website chặn nhúng, chọn “Mở tab riêng”.</div>
 </section>
 <section class="card compactstatus"><div class="muted" id="status">Đang kết nối hai API…</div><div class="muted" id="analysis">Đang tải thống kê…</div><span id="md5state" hidden></span><span id="hustate" hidden></span></section>
 <p class="footer">Bảng báo chỉ hiển thị kết quả API thực tế, không đảm bảo dự đoán hoặc thắng cược.</p>
</div>

<div class="floater md5" id="panel-md5">
 <div class="fhead"><span class="fname">🔴 MD5</span><button class="close" onclick="collapsePanel('md5')" aria-label="Thu nhỏ">×</button></div>
 <div class="miniresult"><b id="md5out">Đang tải…</b><span id="md5issue">Phiên --</span></div>
</div>
<button class="bubble md5" id="bubble-md5" onclick="expandPanel('md5')" title="Mở báo MD5">M</button>
<div class="floater hu" id="panel-hu">
 <div class="fhead"><span class="fname">🔵 HŨ MD5</span><button class="close" onclick="collapsePanel('hu')" aria-label="Thu nhỏ">×</button></div>
 <div class="miniresult"><b id="huout">Đang tải…</b><span id="huissue">Phiên --</span></div>
</div>
<button class="bubble hu" id="bubble-hu" onclick="expandPanel('hu')" title="Mở báo Hũ">H</button>

<script>
const last={md5:'',hu:''}, rowsByType={md5:[],hu:[]};
function collapsePanel(t){document.getElementById('panel-'+t).style.display='none';document.getElementById('bubble-'+t).style.display='block'}
function expandPanel(t){document.getElementById('panel-'+t).style.display='block';document.getElementById('bubble-'+t).style.display='none'}
function esc(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
function classify(s){s=String(s||'').toLowerCase();if(s.includes('tài')||s==='tai'||s==='big')return'tai';if(s.includes('xỉu')||s==='xiu'||s==='small')return'xiu';return''}
function flash(t){const p=document.getElementById('panel-'+t);p.classList.remove('flash');void p.offsetWidth;p.classList.add('flash');if(navigator.vibrate)navigator.vibrate([120,60,120])}
function updatePanel(t,rows){
 const r=rows[0]||{},side=classify(r.side),issue=r.issue||'--';
 document.getElementById(t+'issue').textContent='Phiên '+issue;
 document.getElementById(t+'out').textContent=side?(side==='tai'?'TÀI':'XỈU'):'Chưa có kết quả';
 document.getElementById(t+'state').textContent=side?(side==='tai'?'TÀI':'XỈU'):'Đã nhận dữ liệu';
 const key=(r.issue||'')+'|'+(r.side||'')+'|'+(r.sum||'')+'|'+(r.dice||'');
 if(last[t] && key!==last[t])flash(t);
 last[t]=key;
}
function trend(rows){
 const sides=rows.map(r=>classify(r.side)).filter(Boolean), total=sides.length;
 if(!total)return 'Chưa đủ dữ liệu Tài/Xỉu để thống kê.';
 const tai=sides.filter(x=>x==='tai').length,xiu=total-tai;
 let streak=1;for(let i=1;i<sides.length&&sides[i]===sides[0];i++)streak++;
 return `Trong ${total} kết quả nhận diện được: Tài ${tai} (${(tai/total*100).toFixed(1)}%), Xỉu ${xiu} (${(xiu/total*100).toFixed(1)}%). Chuỗi gần nhất: ${sides[0]==='tai'?'Tài':'Xỉu'} ${streak} phiên liên tiếp.`;
}
async function load(t){
 try{
  const res=await fetch(location.pathname+'?api='+t+'&_='+Date.now(),{cache:'no-store'}),j=await res.json();
  if(!res.ok||!j.ok)throw new Error(j.error||'API lỗi');
  rowsByType[t]=j.rows||[];updatePanel(t,rowsByType[t]);
  document.getElementById('status').textContent='Đang cập nhật • MD5: '+(rowsByType.md5.length?'OK':'đang chờ')+' • Hũ: '+(rowsByType.hu.length?'OK':'đang chờ');
  document.getElementById('analysis').textContent='MD5 — '+trend(rowsByType.md5)+' | Hũ — '+trend(rowsByType.hu);
 }catch(e){
  document.getElementById(t+'state').textContent='Lỗi API';
  document.getElementById(t+'out').textContent=e.message;
  document.getElementById('status').textContent='Có nguồn API chưa kết nối được: '+t.toUpperCase()+' ('+e.message+')';
 }
}
async function tick(){await Promise.all([load('md5'),load('hu')])}
tick();setInterval(tick,3000);
</script>
</body></html>
