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
    // If session IDs are numeric, normalize to newest-first so the predictor
    // never accidentally treats an older result as the latest one.
    $ids=array_column($out,'issue');
    $numeric=count($ids)>1;
    foreach ($ids as $id) { if ($id==='' || !preg_match('/^\d+$/',(string)$id)) { $numeric=false; break; } }
    if ($numeric) usort($out,static function($a,$b){ return (float)$b['issue'] <=> (float)$a['issue']; });
    // Remove duplicate session records while preserving the selected order.
    $seen=[]; $clean=[];
    foreach ($out as $row) { $k=$row['issue']!==''?$row['issue']:sha1($row['side'].'|'.$row['sum'].'|'.$row['dice']); if(isset($seen[$k])) continue; $seen[$k]=true; $clean[]=$row; }
    return ['rows'=>array_slice($clean,0,60),'raw'=>$json];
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
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<title>BETVIP • Dự đoán MD5 & Hũ</title>
<style>
*{box-sizing:border-box}html,body{margin:0;width:100%;height:100%;overflow:hidden;background:#080b14;color:#fff;font-family:Arial,system-ui,sans-serif}
#landing{height:100%;display:flex;align-items:center;justify-content:center;padding:22px;background:radial-gradient(ellipse at top,#253653,#080b14 68%)}
.welcome{width:min(390px,100%);padding:30px 22px;text-align:center;border:1px solid #34445f;border-radius:23px;background:#121d30;box-shadow:0 18px 55px #0009}
.brand{font-size:11px;letter-spacing:4px;font-weight:900;color:#f2cf78}.welcome h1{font-size:25px;margin:13px 0 8px}.welcome p{color:#aab5c8;font-size:13px;line-height:1.5}
#enter{width:100%;margin-top:18px;padding:15px;border:0;border-radius:12px;background:linear-gradient(135deg,#f1cf70,#a66a18);font-size:16px;font-weight:900;color:#211707}
#workspace{display:none;position:fixed;inset:0;background:#000}
#gameframe{position:absolute;inset:0;width:100%;height:100%;border:0;background:#080b14}
#exit{position:fixed;z-index:100;top:calc(env(safe-area-inset-top) + 9px);right:10px;padding:8px 12px;border:1px solid #ffffffa8;border-radius:10px;background:#111c2de8;color:#fff;font-size:12px;font-weight:800}
.panel{position:fixed;z-index:90;left:12px;width:158px;padding:7px 8px 8px;border:1.5px solid #ffffffd9;border-radius:12px;box-shadow:0 7px 20px #0009;touch-action:none;user-select:none;cursor:move;transform-origin:top left}
.panel.rotated{transform:rotate(90deg) translateY(-100%)}
.paneltop{min-width:0}
.paneltools{display:flex;justify-content:flex-end;gap:4px;margin-bottom:3px}
.paneltools button{width:25px;height:21px;border:1px solid #ffffff9c;border-radius:6px;background:#ffffff22;color:#fff;font-size:12px;line-height:16px;font-weight:900;padding:0;cursor:pointer}
#panel-md5{top:85px;background:linear-gradient(130deg,#f36a12,#dc1f2c 75%,#9e0925)}
#panel-hu{top:190px;background:linear-gradient(130deg,#05aee1,#0864c3 75%,#073b91)}
.session{display:flex;flex-direction:column;gap:3px;align-items:center;margin:4px 0 7px;font-size:10px;font-weight:800}
.session b{font-size:11px;letter-spacing:.25px}
.signal{display:inline-block;padding:2px 7px;border-radius:20px;background:#fff;color:#151515;font-size:9px;font-weight:950;box-shadow:0 0 10px #ffffff80}
.signal.weak{background:#222a3a;color:#fff}
.detail{margin-top:5px;text-align:center;font-size:8px;font-weight:700;letter-spacing:.25px;color:#ffffffdc}
.panel{backdrop-filter:blur(8px);border-color:#ffffffeb;box-shadow:0 8px 24px #000b,0 0 13px #ffffff35}
.paneltools button{background:#08101c55}
.side{transition:background .2s,box-shadow .2s;min-height:47px}
.side.chosen{animation:chosenGlow .62s ease-in-out infinite alternate}
@keyframes chosenGlow{from{filter:brightness(.9);box-shadow:0 0 5px #fff;transform:scale(.98)}to{filter:brightness(1.18);box-shadow:0 0 17px #fff,0 0 27px #ffffff88;transform:scale(1.035)}}
.heading{font-size:11px;font-weight:950;letter-spacing:.4px;text-align:center;margin:0 0 4px}
.session{font-size:10px;text-align:center;overflow-wrap:anywhere;margin-bottom:6px}
.sides{display:grid;grid-template-columns:1fr 1fr;gap:6px}
.side{padding:6px 2px;border:1px solid #ffffffa8;border-radius:9px;text-align:center;background:#ffffff12;font-size:12px;font-weight:900}
.side.chosen{background:#fff;color:#151515;box-shadow:0 0 12px #fff;animation:pulse .72s ease-in-out infinite alternate}
.dotbtn{display:block;width:17px;height:17px;margin:4px auto 0;border:2px solid #fff;border-radius:50%;background:#ffffff12;box-shadow:inset 0 0 0 2px #ffffff20}
.side.chosen .dotbtn{background:#fff;box-shadow:0 0 7px #fff,0 0 17px #fff;animation:dotflash .55s ease-in-out infinite alternate}
@keyframes dotflash{from{opacity:.35;transform:scale(.82)}to{opacity:1;transform:scale(1.15)}}
@keyframes pulse{from{opacity:.65;transform:scale(.98)}to{opacity:1;transform:scale(1.02)}}
#bubble-md5,#bubble-hu{display:none;position:fixed;z-index:91;left:12px;width:43px;height:43px;border:2px solid #fff;border-radius:50%;color:white;font-weight:900;box-shadow:0 5px 15px #0009;cursor:pointer}
.panel.hide{display:none!important}

#bubble-md5{top:85px;background:#df2529}#bubble-hu{top:137px;background:#087bc7}
.hide{display:none!important}
#hint{position:fixed;z-index:80;left:50%;bottom:12px;transform:translateX(-50%);max-width:90%;padding:6px 9px;border-radius:8px;background:#080d19d9;color:#fff;font-size:10px;text-align:center;pointer-events:none}
@media(max-width:480px){.panel{left:8px;width:150px;padding:8px}#panel-md5{top:75px}#panel-hu{top:175px}#bubble-md5{top:75px}#bubble-hu{top:125px}}
</style>
</head>
<body>
<div id="landing">
 <main class="welcome">
  <div class="brand">BETVIP • LIVE ALERT</div>
  <h1>TOOL BÁO DỰ ĐOÁN</h1>
  <p>Mở game trong tool. Hai bảng MD5 và Hũ phân tích lịch sử, báo tín hiệu cho phiên kế tiếp.</p>
  <button id="enter">▶ VÀO GAME BETVIP</button>
 </main>
</div>
<div id="workspace">
 <iframe id="gameframe" title="Game Betvip" src="about:blank" allow="fullscreen; autoplay" referrerpolicy="strict-origin-when-cross-origin"></iframe>
 <button id="exit">✕ THOÁT</button>
 <div class="panel" id="panel-md5">
  <div class="paneltop"><div class="paneltools"><button type="button" onclick="rotatePanel('md5')" title="Xoay 90 độ">90°</button><button type="button" onclick="hidePanel('md5')" title="Thu nhỏ">×</button></div>
  <div class="heading">TÀI XỈU MD5</div>
  <div class="session" id="md5-session">Phiên: đang tải</div></div>
  <div class="sides"><div class="side" id="md5-tai">TÀI<span class="dotbtn" aria-hidden="true"></span></div><div class="side" id="md5-xiu">XỈU<span class="dotbtn" aria-hidden="true"></span></div></div>
  <div class="detail" id="md5-detail">Đang phân tích...</div>
 </div>
 <div class="panel" id="panel-hu">
  <div class="paneltop"><div class="paneltools"><button type="button" onclick="rotatePanel('hu')" title="Xoay 90 độ">90°</button><button type="button" onclick="hidePanel('hu')" title="Thu nhỏ">×</button></div>
  <div class="heading">TÀI XỈU HŨ</div>
  <div class="session" id="hu-session">Phiên: đang tải</div></div>
  <div class="sides"><div class="side" id="hu-tai">TÀI<span class="dotbtn" aria-hidden="true"></span></div><div class="side" id="hu-xiu">XỈU<span class="dotbtn" aria-hidden="true"></span></div></div>
  <div class="detail" id="hu-detail">Đang phân tích...</div>
 </div>
 <button id="bubble-md5" onclick="showPanel('md5')">M</button>
 <button id="bubble-hu" onclick="showPanel('hu')">H</button>
 <div id="hint">Kéo để di chuyển • 90° để xoay • × để thu nhỏ</div>
</div>
<script>
const state={md5:{key:'',rows:[]},hu:{key:'',rows:[]}};
let running=false;
function normSide(v){v=String(v||'').toLowerCase();if(v.includes('tài')||v==='tai'||v==='big')return'tai';if(v.includes('xỉu')||v==='xiu'||v==='small')return'xiu';return''}
function nextIssue(issue){
 const x=String(issue||'');
 // Increment a numeric session suffix while preserving leading zeroes.
 const m=x.match(/^(.*?)(\d+)$/);
 if(!m)return x?x+' (kế tiếp)':'chưa xác định';
 const n=(String(Number(m[2])+1)).padStart(m[2].length,'0');
 return m[1]+n;
}
function forecast(rows){
 // Historical ensemble for next-round signal only. rows must be newest-first.
 const seq=rows.map(r=>normSide(r.side)).filter(Boolean).slice(0,120);
 if(seq.length<15)return {pick:'',signal:0,count:seq.length,detail:'Cần ít nhất 15 kết quả hợp lệ'};
 const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));
 const smooth=(wins,n,k=6)=>((wins+ k*.5)/(n+k));
 const pTai=a=>a.length?a.filter(x=>x==='tai').length/a.length:0.5;
 const experts=[];
 // Recency-weighted windows; shorter windows react faster, longer windows stabilize.
 [[8,1.45],[15,1.25],[25,1.0],[40,.75],[80,.45]].forEach(([n,w])=>{
   const a=seq.slice(0,n); if(a.length>=7)experts.push({name:'tần suất '+n,p:smooth(a.filter(x=>x==='tai').length,a.length,7),w});
 });
 // First-, second- and third-order transition models.
 [1,2,3].forEach((order,ix)=>{
   if(seq.length<=order+8)return;
   const ctx=seq.slice(0,order).join('|'); let seen=0,tai=0;
   for(let i=0;i<=seq.length-order-1;i++){
     if(seq.slice(i,i+order).join('|')===ctx){
       seen++; if(seq[i+order]==='tai')tai++;
     }
   }
   if(seen>=3)experts.push({name:'cầu '+order,p:smooth(tai,seen,6),w:[1.05,.85,.55][ix]*Math.min(1,seen/7)});
 });
 // Run-length / streak tendency, learned from historical runs rather than fixed reversal rules.
 let run=1; while(run<seq.length && seq[run]===seq[0])run++;
 let runSame=0,runTotal=0,runOpp=0;
 for(let i=0;i<seq.length-1;i++){
   let len=1; while(i+len<seq.length && seq[i+len]===seq[i])len++;
   if(i+len<seq.length){
     runTotal++; if(len===run){if(seq[i+len]===seq[i])runSame++;else runOpp++;}
   }
   i+=len-1;
 }
 if(runTotal>=4){
   // Empirical next-side tendency after runs of this exact length.
   let n=0,t=0;
   for(let i=0;i<seq.length-1;i++){
     let len=1;while(i+len<seq.length&&seq[i+len]===seq[i])len++;
     if(len===run&&i+len<seq.length){n++;if(seq[i+len]==='tai')t++;}
     i+=len-1;
   }
   if(n>=3)experts.push({name:'độ dài bệt',p:smooth(t,n,5),w:.7*Math.min(1,n/6)});
 }
 // Global repeat-vs-switch tendency, conditional on the latest side.
 let same=0,total=0;
 for(let i=0;i<seq.length-1;i++){total++;if(seq[i]===seq[i+1])same++;}
 if(total>=8){
   const repeat=smooth(same,total,8);
   experts.push({name:'lặp/đảo',p:seq[0]==='tai'?repeat:1-repeat,w:.45});
 }
 // Exponentially weighted recent trend.
 let ew=0,weight=0;
 seq.forEach((v,i)=>{const w=Math.pow(.94,i);ew+=(v==='tai'?1:0)*w;weight+=w;});
 experts.push({name:'xu hướng',p:weight?(.5+(ew/weight-.5)*.8):.5,w:.8});
 // Weighted ensemble and agreement. No claim that this is a real win probability.
 let sum=0,ws=0; experts.forEach(e=>{sum+=e.p*e.w;ws+=e.w;});
 const p=ws?sum/ws:.5, margin=Math.abs(p-.5)*2;
 const votes=experts.map(e=>e.p>=.5?1:0);
 const agree=Math.max(votes.filter(Boolean).length,votes.length-votes.filter(Boolean).length)/votes.length;
 const strength=margin*.62+(agree-.5)*.76;
 // Requested 55–95 display range is a signal score, not a measured success rate.
 const signal=Math.round(clamp(55+strength*40,55,95));
 return {pick:p>=.5?'tai':'xiu',signal,count:seq.length,detail:experts.length+' lớp phân tích'};
}
function paint(type,rows){
 const latest=rows[0]||{},result=forecast(rows),pick=result.pick;
 const target=nextIssue(latest.issue);
 const session=document.getElementById(type+'-session');
 session.innerHTML=pick
   ? '<b>PHIÊN '+escapeHtml(target)+'</b><span class="signal">TÍN HIỆU '+result.signal+'%</span>'
   : '<b>PHIÊN '+escapeHtml(target)+'</b><span class="signal weak">ĐANG THU THẬP</span>';
 document.getElementById(type+'-tai').classList.toggle('chosen',pick==='tai');
 document.getElementById(type+'-xiu').classList.toggle('chosen',pick==='xiu');
 document.getElementById(type+'-detail').textContent=pick?result.detail:'Chưa đủ dữ liệu';
 state[type].key=target+'|'+pick;
}
function escapeHtml(v){
 return String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
async function pollOne(type){
 try{
  const res=await fetch(location.pathname+'?api='+type+'&_='+Date.now(),{cache:'no-store'});
  const j=await res.json();
  if(!res.ok||!j.ok)throw new Error(j.error||'API lỗi');
  state[type].rows=j.rows||[];
  paint(type,state[type].rows);
 }catch(e){
  document.getElementById(type+'-session').textContent='Phiên: lỗi API';
  document.getElementById(type+'-tai').classList.remove('chosen');
  document.getElementById(type+'-xiu').classList.remove('chosen');
 }
}
async function poll(){await Promise.all([pollOne('md5'),pollOne('hu')])}
document.getElementById('enter').onclick=()=>{
 document.getElementById('landing').style.display='none';
 document.getElementById('workspace').style.display='block';
 document.getElementById('gameframe').src='https://game.betvip.fit';
 running=true;poll();
};
document.getElementById('exit').onclick=()=>{
 running=false;
 document.getElementById('gameframe').src='about:blank';
 document.getElementById('workspace').style.display='none';
 document.getElementById('landing').style.display='flex';
};
function hidePanel(t){
 document.getElementById('panel-'+t).classList.add('hide');
 document.getElementById('bubble-'+t).style.display='block';
}
function showPanel(t){
 document.getElementById('panel-'+t).classList.remove('hide');
 document.getElementById('bubble-'+t).style.display='none';
}
function rotatePanel(t){
 document.getElementById('panel-'+t).classList.toggle('rotated');
}
// Drag panels around the game viewport.
document.querySelectorAll('.panel').forEach(panel=>{
 let active=false,sx=0,sy=0,ox=0,oy=0;
 panel.addEventListener('pointerdown',e=>{
  if(e.target.closest('button'))return;
  active=true;panel.setPointerCapture(e.pointerId);
  const r=panel.getBoundingClientRect();sx=e.clientX;sy=e.clientY;ox=parseFloat(panel.style.left)||r.left;oy=parseFloat(panel.style.top)||r.top;
 });
 panel.addEventListener('pointermove',e=>{
  if(!active)return;
  panel.style.left=Math.max(0,Math.min(innerWidth-panel.offsetWidth,ox+e.clientX-sx))+'px';
  panel.style.top=Math.max(0,Math.min(innerHeight-panel.offsetHeight,oy+e.clientY-sy))+'px';
 });
 panel.addEventListener('pointerup',()=>active=false);
 panel.addEventListener('pointercancel',()=>active=false);
});
setInterval(()=>{if(running)poll()},4000);
</script>
</body></html>
