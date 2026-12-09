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
.panel{position:fixed;z-index:90;left:12px;width:142px;padding:6px 7px 7px;border:1.5px solid #ffffffd9;border-radius:12px;box-shadow:0 7px 20px #0009;touch-action:none;user-select:none;cursor:move;transform-origin:top left}
.panel.compact .detail{display:none}.panel.compact{padding-bottom:7px}
.panel.rotated{transform:rotate(90deg);transform-origin:center center}
.paneltop{min-width:0}
.paneltools{display:flex;justify-content:flex-end;gap:4px;margin-bottom:3px}
.paneltools button{width:25px;height:21px;border:1px solid #ffffff9c;border-radius:6px;background:#ffffff22;color:#fff;font-size:12px;line-height:16px;font-weight:900;padding:0;cursor:pointer}
#panel-md5{top:85px;background:linear-gradient(130deg,#f36a12,#dc1f2c 75%,#9e0925)}
#panel-hu{top:190px;background:linear-gradient(130deg,#05aee1,#0864c3 75%,#073b91)}
.session{display:flex;flex-direction:column;gap:3px;align-items:center;margin:4px 0 7px;font-size:10px;font-weight:800}
.session b{font-size:10px;letter-spacing:.2px}
.signal{display:inline-block;padding:2px 7px;border-radius:20px;background:#fff;color:#151515;font-size:9px;font-weight:950;box-shadow:0 0 10px #ffffff80}
.signal.weak{background:#222a3a;color:#fff}
.detail{margin-top:5px;text-align:center;font-size:8px;font-weight:700;letter-spacing:.25px;color:#ffffffdc}
.panel{backdrop-filter:blur(8px);border-color:#ffffffeb;box-shadow:0 8px 24px #000b,0 0 13px #ffffff35}
.paneltools button{background:#08101c55}
.side{transition:background .2s,box-shadow .2s;min-height:47px}
.side.chosen{animation:chosenGlow .62s ease-in-out infinite alternate}
@keyframes chosenGlow{from{filter:brightness(.9);box-shadow:0 0 5px #fff;transform:scale(.98)}to{filter:brightness(1.18);box-shadow:0 0 17px #fff,0 0 27px #ffffff88;transform:scale(1.035)}}
.heading{font-size:10px;font-weight:950;letter-spacing:.6px;text-align:center;margin:0 0 3px}
.session{font-size:9px;text-align:center;overflow-wrap:anywhere;margin:3px 0 5px}
.sides{display:grid;grid-template-columns:1fr 1fr;gap:5px}
.side{padding:5px 2px;border:1px solid #ffffffa8;border-radius:8px;text-align:center;background:#ffffff12;font-size:11px;font-weight:900}
.side.chosen{background:#ffffff12;color:#fff;box-shadow:none;animation:none}
.dotbtn{display:block;width:15px;height:15px;margin:4px auto 0;border:2px solid #fff;border-radius:50%;background:#ffffff12;box-shadow:inset 0 0 0 2px #ffffff20}
.side.chosen .dotbtn{background:transparent;box-shadow:none}.dotbtn i{display:block;width:7px;height:7px;margin:3px auto;border-radius:50%;background:transparent}.side.chosen .dotbtn i{background:#fff;box-shadow:0 0 7px #fff,0 0 13px #fff;animation:dotflash .55s ease-in-out infinite alternate}
@keyframes dotflash{from{opacity:.35;transform:scale(.72)}to{opacity:1;transform:scale(1.3)}}
.choice-label{text-align:center;font-size:8px;font-weight:900;letter-spacing:.7px;margin:1px 0 5px;color:#ffffffdc}
.outcome{margin-top:5px;padding:5px 2px;border-radius:7px;background:#10182755;border:1px solid #ffffff55;text-align:center;font-size:8px;font-weight:950;letter-spacing:.2px;color:#fff}
.outcome.win{background:#087b45;color:#fff}.outcome.loss{background:#9b1c2d;color:#fff}
@keyframes pulse{from{opacity:.65;transform:scale(.98)}to{opacity:1;transform:scale(1.02)}}
#bubble-md5,#bubble-hu{display:none;position:fixed;z-index:91;left:12px;width:43px;height:43px;border:2px solid #fff;border-radius:50%;color:white;font-weight:900;box-shadow:0 5px 15px #0009;cursor:pointer}
.panel.hide{display:none!important}

#bubble-md5{top:85px;background:#df2529}#bubble-hu{top:137px;background:#087bc7}
.hide{display:none!important}
#hint{position:fixed;z-index:80;left:50%;bottom:12px;transform:translateX(-50%);max-width:90%;padding:6px 9px;border-radius:8px;background:#080d19d9;color:#fff;font-size:10px;text-align:center;pointer-events:none}
@media(max-width:480px){.panel{left:8px;width:150px;padding:8px}#panel-md5{top:75px}#panel-hu{top:175px}#bubble-md5{top:75px}#bubble-hu{top:125px}}

/* Giao diện báo kết quả mới: scoreboard ngang, không dùng kiểu thẻ cũ */
.panel.result-card{
  width:258px;left:12px;padding:9px 10px 8px;
  border:1px solid rgba(255,255,255,.22);border-radius:15px;
  background:linear-gradient(145deg,rgba(17,25,43,.97),rgba(7,13,25,.97));
  box-shadow:0 12px 32px rgba(0,0,0,.55),inset 0 1px 0 rgba(255,255,255,.08);
  backdrop-filter:blur(16px);color:#f8fafc;overflow:hidden;
}
#panel-md5{top:82px;border-left:4px solid #fb654f}
#panel-hu{top:196px;border-left:4px solid #38bdf8}
.result-head{display:flex;align-items:center;gap:7px;min-width:0;margin-bottom:8px}
.brand-mark{flex:0 0 auto;font-size:10px;font-weight:950;letter-spacing:1px;color:#fff;background:#ffffff17;border:1px solid #ffffff24;border-radius:6px;padding:4px 6px}
#panel-md5 .brand-mark{color:#ff9a87}
#panel-hu .brand-mark{color:#7dd3fc}
.result-head .session{flex:1;min-width:0;display:block;margin:0;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:10px;color:#cbd5e1;font-weight:700}
.result-head .session b{font-size:11px;color:#fff}
.paneltools{flex:0 0 auto;display:flex;gap:3px;margin:0}
.paneltools button{width:22px;height:21px;border-radius:6px;border:1px solid #ffffff20;background:#ffffff0d;color:#dbeafe;font-size:11px}
.prediction-row{display:flex;align-items:center;gap:9px}
.prediction-title{width:48px;flex:0 0 48px;font-size:8px;line-height:1.25;font-weight:900;letter-spacing:.7px;color:#94a3b8}
.prediction-options{flex:1;display:grid;grid-template-columns:1fr 1fr;gap:7px}
.result-card .side{min-height:37px;display:flex;align-items:center;justify-content:center;gap:7px;padding:5px 8px;border-radius:9px;border:1px solid #ffffff17;background:#ffffff08;color:#aab7c9;font-size:12px;font-weight:950}
.result-card .side.chosen{background:#ffffff14;color:#fff;border-color:#ffffff8a;box-shadow:0 0 14px #ffffff1c;animation:none;transform:none}
.result-card .dotbtn{width:12px;height:12px;flex:0 0 12px;margin:0;border:1.5px solid #718096;background:transparent;box-shadow:none}
.result-card .dotbtn i{width:5px;height:5px;margin:2px auto;background:transparent}
.result-card .side.chosen .dotbtn{border-color:#fff;box-shadow:0 0 8px #fff}
.result-card .side.chosen .dotbtn i{width:6px;height:6px;margin:1.5px auto;background:#fff;box-shadow:0 0 7px #fff;animation:dotflash .55s infinite alternate}
.result-card .outcome{margin-top:8px;padding:6px 8px;text-align:left;border:0;border-top:1px solid #ffffff18;border-radius:0;background:transparent;color:#aab7c9;font-size:9px;letter-spacing:.45px}
.result-card .outcome.win{color:#4ade80;background:transparent}
.result-card .outcome.loss{color:#fb7185;background:transparent}
.result-card.compact .prediction-row{display:none}
.result-card.compact .outcome{margin-top:4px}
@media(max-width:480px){.panel.result-card{width:250px;left:8px;padding:8px 9px}#panel-md5{top:75px}#panel-hu{top:184px}}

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
 <div class="panel result-card" id="panel-md5">
  <div class="result-head">
    <div class="brand-mark">MD5</div>
    <div class="session" id="md5-session">Phiên: đang tải</div>
    <div class="paneltools">
      <button type="button" onclick="rotatePanel('md5')" title="Xoay 90 độ">O</button>
      <button type="button" onclick="toggleCompact('md5')" title="Thu gọn">−</button>
      <button type="button" onclick="hidePanel('md5')" title="Ẩn">×</button>
    </div>
  </div>
  <div class="prediction-row">
    <div class="prediction-title">DỰ ĐOÁN</div>
    <div class="prediction-options">
      <div class="side" id="md5-tai">TÀI<span class="dotbtn" aria-hidden="true"><i></i></span></div>
      <div class="side" id="md5-xiu">XỈU<span class="dotbtn" aria-hidden="true"><i></i></span></div>
    </div>
  </div>
  <div class="outcome" id="md5-outcome">PHIÊN TRƯỚC: CHỜ</div>
</div>
 <div class="panel result-card" id="panel-hu">
  <div class="result-head">
    <div class="brand-mark">HŨ</div>
    <div class="session" id="hu-session">Phiên: đang tải</div>
    <div class="paneltools">
      <button type="button" onclick="rotatePanel('hu')" title="Xoay 90 độ">O</button>
      <button type="button" onclick="toggleCompact('hu')" title="Thu gọn">−</button>
      <button type="button" onclick="hidePanel('hu')" title="Ẩn">×</button>
    </div>
  </div>
  <div class="prediction-row">
    <div class="prediction-title">DỰ ĐOÁN</div>
    <div class="prediction-options">
      <div class="side" id="hu-tai">TÀI<span class="dotbtn" aria-hidden="true"><i></i></span></div>
      <div class="side" id="hu-xiu">XỈU<span class="dotbtn" aria-hidden="true"><i></i></span></div>
    </div>
  </div>
  <div class="outcome" id="hu-outcome">PHIÊN TRƯỚC: CHỜ</div>
</div>
 <button id="bubble-md5" onclick="showPanel('md5')">M</button>
 <button id="bubble-hu" onclick="showPanel('hu')">H</button>
 <div id="hint">MD5 / Hũ • Phiên • Tài - Xỉu • Chấm nháy • Phiên trước thắng/thua • O xoay 90°</div>
</div>
<script>
const state={md5:{key:'',rows:[],predictions:{},settled:{}},hu:{key:'',rows:[],predictions:{},settled:{}}};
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
 // 100 tầng thống kê với các cửa sổ lịch sử 5-104 phiên.
 // Không có thuật toán nào bảo đảm dự đoán đúng kết quả ngẫu nhiên.
 const seq=rows.map(r=>normSide(r.side)).filter(Boolean).slice(0,300);
 if(seq.length<20)return {pick:'',count:seq.length,detail:'Chưa đủ dữ liệu'};
 let score=0,totalWeight=0,agreeTai=0,agreeXiu=0;
 for(let layer=1;layer<=100;layer++){
   const size=4+layer, sample=seq.slice(0,Math.min(size,seq.length));
   if(sample.length<5)continue;
   let tai=0;for(const v of sample)if(v==='tai')tai++;
   const p=(tai+2.5)/(sample.length+5),w=1/Math.sqrt(layer);
   score+=(p-.5)*w;totalWeight+=w;
   if(p>=.5)agreeTai++;else agreeXiu++;
 }
 let patternScore=0,patternWeight=0;
 for(let order=2;order<=6;order++){
   if(seq.length<order+8)continue;
   const context=seq.slice(0,order).join('|');let n=0,tai=0;
   for(let i=1;i+order<seq.length;i++){
     if(seq.slice(i,i+order).join('|')===context){n++;if(seq[i-1]==='tai')tai++;}
   }
   if(n>=3){const p=(tai+2)/(n+4),w=Math.min(1,n/8)/(order*.7);patternScore+=(p-.5)*w;patternWeight+=w;}
 }
 const base=totalWeight?score/totalWeight:0;
 const pattern=patternWeight?patternScore/patternWeight:0;
 const finalScore=base*.8+pattern*.2;
 return {pick:finalScore>=0?'tai':'xiu',count:seq.length,
   detail:'100 tầng thống kê · đồng thuận '+Math.round(100*Math.max(agreeTai,agreeXiu)/Math.max(1,agreeTai+agreeXiu))+'%'};
}
function paint(type,rows){
 const latest=rows[0]||{},result=forecast(rows),pick=result.pick;
 const actual=normSide(latest.side),sid=String(latest.issue||'');
 const panelState=state[type];
 // Resolve only a prediction that was saved for this exact session; never guess a win/loss.
 const prior=panelState.predictions[sid];
 const outcome=document.getElementById(type+'-outcome');
 if(prior&&actual&&!panelState.settled[sid]){
   panelState.settled[sid]=actual===prior.pick?'win':'loss';
 }
 const settled=panelState.settled[sid];
 outcome.className='outcome'+(settled==='win'?' win':settled==='loss'?' loss':'');
 outcome.textContent=settled==='win'?'PHIÊN TRƯỚC: THẮNG':settled==='loss'?'PHIÊN TRƯỚC: THUA':'PHIÊN TRƯỚC: CHỜ KẾT QUẢ';
 const target=nextIssue(latest.issue);
 const session=document.getElementById(type+'-session');
 session.innerHTML='<b>Phiên '+escapeHtml(target)+'</b>'+(pick?'':'<span class="signal weak">ĐANG THU THẬP</span>');
 document.getElementById(type+'-tai').classList.toggle('chosen',pick==='tai');
 document.getElementById(type+'-xiu').classList.toggle('chosen',pick==='xiu');
 const detail=document.getElementById(type+'-detail');if(detail)detail.textContent=pick?result.detail:'Chưa đủ dữ liệu hợp lệ';
 if(pick)panelState.predictions[target]={pick,from:String(latest.issue||'')};
 panelState.key=target+'|'+pick;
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
  document.getElementById(type+'-outcome').textContent='PHIÊN TRƯỚC: CHƯA CÓ DỮ LIỆU';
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
function toggleCompact(t){
 document.getElementById('panel-'+t).classList.toggle('compact');
}
const rotations={md5:0,hu:0};
function rotatePanel(t){
 rotations[t]=(rotations[t]+90)%360;
 const panel=document.getElementById('panel-'+t);
 panel.style.transform='rotate('+rotations[t]+'deg)';
 panel.style.transformOrigin='center center';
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
