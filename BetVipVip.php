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
.panel{position:fixed;z-index:90;left:12px;width:166px;padding:9px 10px 10px;border:1.5px solid #fff;border-radius:14px;box-shadow:0 8px 24px #0009;touch-action:none;user-select:none;cursor:move}
.panel.landscape{width:280px;display:grid;grid-template-columns:105px 1fr;grid-template-rows:auto auto;column-gap:8px;align-items:center}
.panel.landscape .paneltop{grid-column:1;grid-row:1}
.panel.landscape .sides{grid-column:2;grid-row:1 / span 2}
.panel.landscape .session{margin:4px 0 0}
.paneltop{min-width:0}
.paneltools{display:flex;justify-content:center;gap:5px;margin-bottom:5px}
.paneltools button{width:23px;height:21px;border:1px solid #ffffff9c;border-radius:6px;background:#ffffff22;color:#fff;font-size:14px;line-height:16px;font-weight:900;padding:0;cursor:pointer}
.panel.landscape .paneltools{justify-content:flex-start}
#panel-md5{top:85px;background:linear-gradient(130deg,#f36a12,#dc1f2c 75%,#9e0925)}
#panel-hu{top:190px;background:linear-gradient(130deg,#05aee1,#0864c3 75%,#073b91)}
.heading{font-size:12px;font-weight:950;letter-spacing:.5px;text-align:center;margin-bottom:7px}
.session{font-size:10px;text-align:center;overflow-wrap:anywhere;margin-bottom:8px}
.sides{display:grid;grid-template-columns:1fr 1fr;gap:7px}
.side{padding:7px 2px;border:1px solid #ffffffa8;border-radius:10px;text-align:center;background:#ffffff12;font-size:13px;font-weight:900}
.side.chosen{background:#fff;color:#151515;box-shadow:0 0 14px #fff;animation:pulse .72s ease-in-out infinite alternate}
.dotbtn{display:block;width:25px;height:25px;margin:6px auto 0;border:2px solid #fff;border-radius:50%;background:#ffffff12;box-shadow:inset 0 0 0 2px #ffffff20}
.side.chosen .dotbtn{background:#fff;box-shadow:0 0 7px #fff,0 0 17px #fff;animation:dotflash .55s ease-in-out infinite alternate}
@keyframes dotflash{from{opacity:.35;transform:scale(.82)}to{opacity:1;transform:scale(1.15)}}
@keyframes pulse{from{opacity:.65;transform:scale(.98)}to{opacity:1;transform:scale(1.02)}}
#bubble-md5,#bubble-hu{display:none;position:fixed;z-index:91;left:12px;width:43px;height:43px;border:2px solid #fff;border-radius:50%;color:white;font-weight:900;box-shadow:0 5px 15px #0009;cursor:pointer}
.panel.hide{display:none!important}
@media(max-width:480px){.panel.landscape{width:min(270px,calc(100vw - 16px));grid-template-columns:90px 1fr}}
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
  <p>Mở game trong tool. Hai bảng MD5 và Hũ sẽ báo lựa chọn cho phiên tiếp theo.</p>
  <button id="enter">▶ VÀO GAME BETVIP</button>
 </main>
</div>
<div id="workspace">
 <iframe id="gameframe" title="Game Betvip" src="about:blank" allow="fullscreen; autoplay" referrerpolicy="strict-origin-when-cross-origin"></iframe>
 <button id="exit">✕ THOÁT</button>
 <div class="panel" id="panel-md5">
  <div class="paneltop"><div class="paneltools"><button type="button" onclick="rotatePanel('md5')" title="Xoay ngang/dọc">↔</button><button type="button" onclick="hidePanel('md5')" title="Thu nhỏ">×</button></div>
  <div class="heading">TÀI XỈU MD5</div>
  <div class="session" id="md5-session">Phiên: đang tải</div></div>
  <div class="sides"><div class="side" id="md5-tai">TÀI<span class="dotbtn" aria-hidden="true"></span></div><div class="side" id="md5-xiu">XỈU<span class="dotbtn" aria-hidden="true"></span></div></div>
 </div>
 <div class="panel" id="panel-hu">
  <div class="paneltop"><div class="paneltools"><button type="button" onclick="rotatePanel('hu')" title="Xoay ngang/dọc">↔</button><button type="button" onclick="hidePanel('hu')" title="Thu nhỏ">×</button></div>
  <div class="heading">TÀI XỈU HŨ</div>
  <div class="session" id="hu-session">Phiên: đang tải</div></div>
  <div class="sides"><div class="side" id="hu-tai">TÀI<span class="dotbtn" aria-hidden="true"></span></div><div class="side" id="hu-xiu">XỈU<span class="dotbtn" aria-hidden="true"></span></div></div>
 </div>
 <button id="bubble-md5" onclick="showPanel('md5')">M</button>
 <button id="bubble-hu" onclick="showPanel('hu')">H</button>
 <div id="hint">Kéo bảng báo để di chuyển • Bấm nút bong bóng để mở lại</div>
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
 const n=(BigInt(m[2])+1n).toString().padStart(m[2].length,'0');
 return m[1]+n;
}
function forecast(rows){
 // Multi-expert historical model. All experts predict the next item from
 // information strictly older than the target; confidence is signal strength,
 // not a guaranteed win probability.
 const seq=rows.map(r=>normSide(r.side)).filter(Boolean).slice(0,60);
 if(seq.length<12)return {pick:'',confidence:0,count:seq.length};
 const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));
 const pTai=a=>a.length?a.filter(x=>x==='tai').length/a.length:.5;
 const blend=(p,n,prior=.5,k=8)=>(p*n+prior*k)/(n+k);
 const experts=[];
 // Recency experts with smoothing.
 for(const n of [6,10,16,24,40]){
   const a=seq.slice(0,n); if(a.length>=5)experts.push({p:blend(pTai(a),a.length),w:[1.25,1.15,1,.8,.55][[6,10,16,24,40].indexOf(n)]});
 }
 // First-order Markov: outcome historically following the latest side.
 const last=seq[0]; let n1=0,t1=0;
 for(let i=0;i<seq.length-1;i++)if(seq[i]===last){n1++;if(seq[i+1]==='tai')t1++;}
 if(n1>=3)experts.push({p:blend(t1/n1,n1),w:.9*Math.min(1,n1/7)});
 // Second-order context: outcome following the latest two-result pattern.
 const prev=seq[1]; let n2=0,t2=0;
 for(let i=0;i<seq.length-2;i++)if(seq[i]===last&&seq[i+1]===prev){n2++;if(seq[i+2]==='tai')t2++;}
 if(n2>=2)experts.push({p:blend(t2/n2,n2),w:.65*Math.min(1,n2/5)});
 // Alternation / repeat tendency measured across all adjacent pairs.
 let same=0,pairs=0;
 for(let i=0;i<seq.length-1;i++){pairs++;if(seq[i]===seq[i+1])same++;}
 const repeatRate=blend(same/pairs,pairs);
 const repeatPick=(last==='tai'?repeatRate:1-repeatRate);
 experts.push({p:repeatPick,w:.35});
 // Blend the independent signals. Small samples are smoothed toward 50/50;
 // this reduces overreaction to short streaks and noisy patterns.
 const calibrated=experts;
 let total=0,score=0;
 calibrated.forEach(e=>{score+=e.p*e.w;total+=e.w;});
 const p=total?score/total:.5;
 // Require a real margin; otherwise choose the statistically leading side but
 // mark confidence as weak so the UI does not imply certainty.
 const margin=Math.abs(p-.5)*2;
 const agreement=Math.max(calibrated.filter(e=>e.p>=.5).length,calibrated.filter(e=>e.p<.5).length)/Math.max(1,calibrated.length);
 const confidence=Math.round(clamp((margin*.65+(agreement-.5)*.35)*100,0,95));
 return {pick:p>=.5?'tai':'xiu',confidence,count:seq.length};
}
function paint(type,rows){
 const latest=rows[0]||{},result=forecast(rows),pick=result.pick;
 const target=nextIssue(latest.issue);
 const session=document.getElementById(type+'-session');
 session.textContent=pick?'Phiên: '+target+' • Tín hiệu '+result.confidence+'%':'Phiên: '+target+' • Chờ thêm dữ liệu';
 document.getElementById(type+'-tai').classList.toggle('chosen',pick==='tai');
 document.getElementById(type+'-xiu').classList.toggle('chosen',pick==='xiu');
 const key=target+'|'+pick;
 state[type].key=key;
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
 document.getElementById('panel-'+t).classList.toggle('landscape');
}
// Drag panels around the game viewport.
document.querySelectorAll('.panel').forEach(panel=>{
 let active=false,sx=0,sy=0,ox=0,oy=0;
 panel.addEventListener('pointerdown',e=>{
  if(e.target.closest('button'))return;
  active=true;panel.setPointerCapture(e.pointerId);
  const r=panel.getBoundingClientRect();sx=e.clientX;sy=e.clientY;ox=r.left;oy=r.top;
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
