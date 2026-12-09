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
:root{color-scheme:dark;--line:#2a3852;--muted:#aab5c8}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 50% 0,#263653 0,#080b14 62%);color:#f7f8fb;font:15px system-ui,-apple-system,Arial}
#landing{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;text-align:center}
.welcome{width:min(440px,100%);padding:34px 22px;border:1px solid #34445f;border-radius:26px;background:linear-gradient(145deg,#18243a,#0e1625);box-shadow:0 22px 65px #0008}
.brand{color:#f2cf78;font-size:12px;letter-spacing:5px;font-weight:900}
.welcome h1{font-size:28px;margin:13px 0 8px}.welcome p{color:var(--muted);line-height:1.55;margin:0}
.launch{display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;margin-top:24px;padding:16px 20px;border:0;border-radius:14px;background:linear-gradient(135deg,#f1cf70,#a66a18);color:#211707;font-size:17px;font-weight:950;cursor:pointer;box-shadow:0 8px 26px #d69b3140}
#workspace{display:none;min-height:100vh;padding:0 12px 18px}
.gamebar{position:sticky;top:0;z-index:10;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px;background:#101a2b;border-bottom:1px solid var(--line)}
.gamebar b{font-size:13px}.gamebar button,.gamebar a{border:1px solid #6d5a32;background:#302716;color:#f6d88e;border-radius:9px;padding:8px 10px;text-decoration:none;font-size:12px;font-weight:800}
#gameframe{display:block;width:100%;height:calc(100vh - 55px);min-height:480px;border:0;background:#080b14}
#framehint{padding:8px 12px;color:var(--muted);font-size:11px;text-align:center}
#statusline{padding:8px 12px;color:var(--muted);font-size:11px;text-align:center}
.floatcard{position:fixed;z-index:30;left:12px;width:194px;padding:10px 11px 11px;border:2px solid #fff;border-radius:17px;box-shadow:0 12px 32px #000a;touch-action:none;user-select:none;cursor:move}
.floatcard.md5{top:105px;background:linear-gradient(130deg,#ff7900,#e51f27 72%,#a90025)}
.floatcard.hu{top:220px;background:linear-gradient(130deg,#04b5e9,#0866c7 72%,#073b91)}
.fhead{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px}
.fname{font-size:13px;font-weight:950;letter-spacing:1px;text-shadow:0 1px 3px #0006}
.tools{display:flex;gap:4px}
.tools button{border:0;background:#ffffff22;color:white;border-radius:7px;font-size:18px;line-height:22px;width:25px;height:25px;cursor:pointer}
.predtitle{text-align:center;font-size:9px;letter-spacing:1px;font-weight:800;opacity:.9;margin:0 0 7px}
.predgrid{display:grid;grid-template-columns:1fr 1fr;gap:7px}
.pred{border:1px solid #ffffffb8;border-radius:12px;background:#ffffff12;padding:7px 3px;text-align:center;transition:.15s}
.pred b{display:block;font-size:15px}
.pred i{display:block;width:29px;height:29px;margin:5px auto 0;border:2px solid #fff;border-radius:50%;background:#ffffff12}
.pred.active{background:#ffffff35;box-shadow:0 0 15px #fff9,inset 0 0 12px #fff5}
.pred.active i{background:#fff;box-shadow:0 0 15px #fff}
.pred.active b:after{content:" •";font-size:10px}
.predmeta{text-align:center;font-size:10px;font-weight:800;margin-top:8px;overflow-wrap:anywhere}
.predconf{text-align:center;font-size:9px;opacity:.88;margin-top:3px}
.floatcard.flash{animation:flash .65s ease-in-out 3}
@keyframes flash{0%,100%{filter:brightness(1)}50%{filter:brightness(1.8);box-shadow:0 0 24px #fff,0 0 45px currentColor}}
.bubble{display:none;position:fixed;z-index:31;left:12px;width:46px;height:46px;border:2px solid white;border-radius:50%;color:#fff;font-weight:950;box-shadow:0 5px 16px #0009;cursor:pointer}
.bubble.md5{background:#ed3022;top:105px}.bubble.hu{background:#087bc7;top:160px}
#analysis{position:fixed;z-index:15;bottom:10px;right:10px;max-width:calc(100vw - 220px);padding:7px 9px;border-radius:9px;background:#08111dcc;color:#b7c4d8;font-size:9px;pointer-events:none}
@media(max-width:560px){.welcome h1{font-size:24px}.floatcard{left:8px;width:174px;padding:8px 9px}.floatcard.md5{top:92px}.floatcard.hu{top:194px}.bubble{left:8px}.bubble.md5{top:92px}.bubble.hu{top:144px}#gameframe{height:calc(100vh - 52px);min-height:430px}#analysis{max-width:calc(100vw - 195px);font-size:8px}}
</style>
</head>
<body>
<div id="landing">
 <main class="welcome">
  <div class="brand">BETVIP • SMART ALERT</div>
  <h1>TOOL DỰ ĐOÁN TÀI XỈU</h1>
  <p>Vào giao diện game và theo dõi dự đoán phiên tiếp theo ngay trên cùng trang.</p>
  <button class="launch" id="enterGame">▶ MỞ GAME BETVIP</button>
 </main>
</div>
<div id="workspace">
 <div class="gamebar"><b>🎮 BETVIP • GAME + DỰ ĐOÁN</b><div><button id="backHome">Trang đầu</button> <a href="https://game.betvip.fit" target="_blank" rel="noopener noreferrer">Mở tab ↗</a></div></div>
 <iframe id="gameframe" title="Game Betvip" src="about:blank" allow="fullscreen; autoplay" referrerpolicy="strict-origin-when-cross-origin"></iframe>
 <div id="framehint">Nếu game không tải do website chặn iframe, hãy chọn “Mở tab”. Các bảng dự đoán vẫn hoạt động.</div>
 <div id="statusline">Đang kết nối API MD5 và Hũ…</div>
</div>

<div class="floatcard md5" id="panel-md5" style="display:none">
 <div class="fhead"><span class="fname">🔴 MD5</span><div class="tools"><button onclick="collapsePanel('md5')" aria-label="Thu nhỏ">×</button></div></div>
 <div class="predtitle">DỰ ĐOÁN PHIÊN TIẾP THEO</div>
 <div class="predgrid"><div class="pred" id="md5-tai"><b>TÀI</b><i></i></div><div class="pred" id="md5-xiu"><b>XỈU</b><i></i></div></div>
 <div class="predmeta" id="md5issue">Đang phân tích…</div><div class="predconf" id="md5conf">Chờ dữ liệu lịch sử</div>
</div>
<button class="bubble md5" id="bubble-md5" onclick="expandPanel('md5')">M</button>

<div class="floatcard hu" id="panel-hu" style="display:none">
 <div class="fhead"><span class="fname">🔵 HŨ</span><div class="tools"><button onclick="collapsePanel('hu')" aria-label="Thu nhỏ">×</button></div></div>
 <div class="predtitle">DỰ ĐOÁN PHIÊN TIẾP THEO</div>
 <div class="predgrid"><div class="pred" id="hu-tai"><b>TÀI</b><i></i></div><div class="pred" id="hu-xiu"><b>XỈU</b><i></i></div></div>
 <div class="predmeta" id="huissue">Đang phân tích…</div><div class="predconf" id="huconf">Chờ dữ liệu lịch sử</div>
</div>
<button class="bubble hu" id="bubble-hu" onclick="expandPanel('hu')">H</button>
<div id="analysis"></div>
<script>
const lastPrediction={md5:'',hu:''},rowsByType={md5:[],hu:[]};
let active=false;
function collapsePanel(t){const p=document.getElementById('panel-'+t);p.style.display='none';document.getElementById('bubble-'+t).style.display='block'}
function expandPanel(t){document.getElementById('panel-'+t).style.display='block';document.getElementById('bubble-'+t).style.display='none'}
function classify(s){s=String(s||'').toLowerCase();if(s.includes('tài')||s==='tai'||s==='big')return'tai';if(s.includes('xỉu')||s==='xiu'||s==='small')return'xiu';return''}
function flash(t){const p=document.getElementById('panel-'+t);p.classList.remove('flash');void p.offsetWidth;p.classList.add('flash');if(navigator.vibrate)navigator.vibrate([100,50,100])}
function predictNext(rows){
 // Rows from API are assumed newest-first. Use recent frequency + transitions
 // after the latest observed side; only a heuristic, not a guaranteed forecast.
 const seq=rows.map(r=>classify(r.side)).filter(Boolean).slice(0,30);
 if(seq.length<6)return {side:'',confidence:0,n:seq.length,reason:'Cần ít nhất 6 kết quả'};
 const recent=seq.slice(0,12), freqTai=recent.filter(x=>x==='tai').length/ recent.length;
 const latest=seq[0], transitions={tai:{tai:0,xiu:0},xiu:{tai:0,xiu:0}};
 for(let i=0;i<seq.length-1;i++) transitions[seq[i+1]][seq[i]]++;
 const after=transitions[latest], total=after.tai+after.xiu;
 const transitionTai=total?(after.tai/total):0.5;
 const score=.55*freqTai+.45*transitionTai;
 const side=score>=.5?'tai':'xiu';
 const confidence=Math.round(Math.max(score,1-score)*100);
 return {side,confidence,n:seq.length,reason:'Thống kê '+seq.length+' phiên'};
}
function renderPrediction(t,rows){
 const p=predictNext(rows),r=rows[0]||{};
 const issue=r.issue||'chưa có mã phiên';
 const target=String(issue);
 document.getElementById(t+'issue').textContent='Dự đoán phiên kế: '+(target==='chưa có mã phiên'?'chưa rõ':target);
 document.getElementById(t+'conf').textContent=p.side?('Chọn '+(p.side==='tai'?'TÀI':'XỈU')+' • tham khảo '+p.confidence+'% • '+p.reason):p.reason;
 document.getElementById(t+'-tai').classList.toggle('active',p.side==='tai');
 document.getElementById(t+'-xiu').classList.toggle('active',p.side==='xiu');
 const key=p.side+'|'+target;
 if(lastPrediction[t] && key!==lastPrediction[t])flash(t);
 lastPrediction[t]=key;
 return p;
}
async function load(t){
 try{
  const res=await fetch(location.pathname+'?api='+t+'&_='+Date.now(),{cache:'no-store'}),j=await res.json();
  if(!res.ok||!j.ok)throw new Error(j.error||'API lỗi');
  rowsByType[t]=j.rows||[];
  const p=renderPrediction(t,rowsByType[t]);
  document.getElementById('statusline').textContent='API MD5: '+(rowsByType.md5.length?'OK':'…')+' • API Hũ: '+(rowsByType.hu.length?'OK':'…');
  document.getElementById('analysis').textContent=t.toUpperCase()+': '+(p.side?('đề xuất tham khảo '+(p.side==='tai'?'TÀI':'XỈU')+' ('+p.confidence+'%)'):'chưa đủ dữ liệu');
 }catch(e){
  document.getElementById(t+'issue').textContent='Lỗi kết nối API';
  document.getElementById(t+'conf').textContent=e.message;
 }
}
async function poll(){await Promise.all([load('md5'),load('hu')])}
document.getElementById('enterGame').addEventListener('click',()=>{
 document.getElementById('landing').style.display='none';
 document.getElementById('workspace').style.display='block';
 document.getElementById('panel-md5').style.display='block';
 document.getElementById('panel-hu').style.display='block';
 document.getElementById('gameframe').src='https://game.betvip.fit';
 active=true;poll();
});
document.getElementById('backHome').addEventListener('click',()=>{
 active=false;document.getElementById('workspace').style.display='none';
 document.getElementById('landing').style.display='flex';
 document.getElementById('panel-md5').style.display='none';
 document.getElementById('panel-hu').style.display='none';
 document.getElementById('bubble-md5').style.display='none';
 document.getElementById('bubble-hu').style.display='none';
 document.getElementById('gameframe').src='about:blank';
});
setInterval(()=>{if(active)poll()},4000);
// Drag each floating panel with pointer/touch; keep it within viewport.
document.querySelectorAll('.floatcard').forEach(panel=>{
 let dragging=false,sx=0,sy=0,left=0,top=0;
 panel.addEventListener('pointerdown',e=>{
  if(e.target.closest('button'))return;
  dragging=true;panel.setPointerCapture(e.pointerId);
  const r=panel.getBoundingClientRect();sx=e.clientX;sy=e.clientY;left=r.left;top=r.top;
 });
 panel.addEventListener('pointermove',e=>{
  if(!dragging)return;
  const x=Math.max(0,Math.min(innerWidth-panel.offsetWidth,left+e.clientX-sx));
  const y=Math.max(0,Math.min(innerHeight-panel.offsetHeight,top+e.clientY-sy));
  panel.style.left=x+'px';panel.style.top=y+'px';panel.style.right='auto';
 });
 panel.addEventListener('pointerup',()=>dragging=false);
 panel.addEventListener('pointercancel',()=>dragging=false);
});
</script>
</body></html>
