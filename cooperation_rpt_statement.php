<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 10);

    /* 업체 거래명세서 / 잔액확인서
     *  - 업체 1개, 기간(출발일 기준) : 기초잔액 → 거래(수금예정 +, 지급예정 −, 입금 −, 지급 +) → 기말잔액
     *  - 잔액 = 업체로부터 받을 돈(+) / 업체에 줄 돈(−). list1 의 credit − debit − 입금 과 같은 부호
     *  - 가예약(READY) 은 명세에 넣지 않음 (list2 총합계 기준)
     */
    $rand_id = coopRptParam("rand_id");
    $sdate   = coopRptYMD(coopRptParam("sdate"), date("Y-m-01"));
    $edate   = coopRptYMD(coopRptParam("edate"), date("Y-m-t"));
    // 기초잔액 산정 시작일: 이 날짜 이전 거래는 무시 (오래된 미정산이 수십만불 쌓여 있어 기본은 해당 연도 1/1)
    $bfrom   = coopRptYMD(coopRptParam("bfrom"), substr($sdate,0,4)."-01-01");
    if ($bfrom > $sdate) $bfrom = $sdate;
    $mode    = coopRptParam("mode");
    $comps   = coopRptCompanies();
    $comp    = isset($comps[$rand_id]) ? $comps[$rand_id] : null;

    $open = 0; $openOld = 0; $close = 0; $lines = array(); $sumC = 0; $sumD = 0; $sumPayIn = 0; $sumPayOut = 0; $cnt = 0; $pcnt = 0;
    if ($comp) {
        $rid = mysql_real_escape_string($rand_id);
        $bw  = coopRptBaseWhere() . " AND b.rev_status!='READY' ";
        // 기초잔액: bfrom ~ 기간 시작 전 (credit − debit − 입금). bfrom 이전 누적은 참고용으로 따로 계산
        $r = mysql_fetch_assoc(mysql_query("SELECT COALESCE(SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE -a.amt END),0) s,
                       COALESCE(SUM(CASE WHEN b.stDate < '$bfrom' THEN (CASE WHEN a.money_type='credit' THEN a.amt ELSE -a.amt END) ELSE 0 END),0) old
                FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                WHERE $bw AND a.part_id='$rid' AND b.stDate < '$sdate'", $dbConn));
        $p = mysql_fetch_assoc(mysql_query("SELECT COALESCE(SUM(p.payment),0) s,
                       COALESCE(SUM(CASE WHEN b.stDate < '$bfrom' THEN p.payment ELSE 0 END),0) old
                FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                WHERE $bw AND p.rand_id='$rid' AND b.stDate < '$sdate'", $dbConn));
        $openOld = round($r['old'] - $p['old'], 2);                 // bfrom 이전 누적 (명세에 미포함)
        $open    = round(($r['s'] - $p['s']) - $openOld, 2);        // bfrom ~ sdate 직전

        // 기간 내 업체금액 행
        $rst = mysql_query("SELECT b.stDate d, a.seq_no, a.reserveCode, b.p_name, b.p_cnt, a.money_type, a.amt, a.p_memo, a.status
                FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                WHERE $bw AND a.part_id='$rid' AND b.stDate BETWEEN '$sdate' AND '$edate' AND a.amt<>0
                ORDER BY b.stDate, a.seq_no", $dbConn);
        while ($rst && ($x = mysql_fetch_assoc($rst))) {
            $x['kind'] = ($x['money_type']=='credit') ? '수금예정' : '지급예정';
            $x['delta'] = ($x['money_type']=='credit') ? $x['amt'] : -$x['amt'];
            $lines[] = $x; $cnt++; $pcnt += $x['p_cnt'];
            if ($x['money_type']=='credit') $sumC += $x['amt']; else $sumD += $x['amt'];
        }
        // 기간 내 입금/지급 기록 (예약 출발일 기준 정렬, 거래일 표시)
        $rst = mysql_query("SELECT b.stDate d, p.seq_no, p.reserveCode, b.p_name, 0 p_cnt, p.trans_type money_type, p.payment amt, p.tr_date, p.pay_method, p.tr_bank, p.set_memo p_memo
                FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                WHERE $bw AND p.rand_id='$rid' AND b.stDate BETWEEN '$sdate' AND '$edate' AND p.payment<>0
                ORDER BY b.stDate, p.seq_no", $dbConn);
        while ($rst && ($x = mysql_fetch_assoc($rst))) {
            $x['kind'] = ($x['amt'] > 0) ? '입금' : '지급';
            $x['delta'] = -$x['amt'];
            $x['status'] = '';
            $lines[] = $x;
            if ($x['amt'] > 0) $sumPayIn += $x['amt']; else $sumPayOut += -$x['amt'];
        }
        usort($lines, function($a,$b){ return strcmp($a['d'].$a['reserveCode'].$a['kind'], $b['d'].$b['reserveCode'].$b['kind']); });
        $close = round($open + $sumC - $sumD - $sumPayIn + $sumPayOut, 2);
    }

    $title = "거래명세서 ".($comp ? $comp['kor_name']." ({$rand_id})" : "")." $sdate ~ $edate";

    if ($comp && coopRptParam("excel") == "1") {
        $rows = array(array('', '', '기초잔액', '', '', '', '', '', coopRptMoney($open,false)));
        $bal = $open;
        foreach ($lines as $l) { $bal += $l['delta'];
            $rows[] = array($l['d'], $l['reserveCode'], $l['kind'], $l['p_name'], $l['p_cnt'] ?: '', $l['delta']>0 ? abs($l['delta']) : '', $l['delta']<0 ? abs($l['delta']) : '', $l['p_memo'], round($bal,2)); }
        $rows[] = array('', '', '기말잔액', '', '', '', '', '', coopRptMoney($close,false));
        coopRptExcel("statement_{$rand_id}_{$sdate}_{$edate}.xlsx", $title, array('출발일','예약번호','구분','상품명','인원','받을돈(+)','줄돈(−)','메모','잔액'), $rows, array(4,5,6,8));
    }

    /* 메일: 폼에 적은 주소로 명세 HTML 발송 (업체 email 은 member_list 에 거의 없음) */
    function stmtTableHtml($open, $lines, $close, $inline = false) {
        $b = $inline ? "style='border:1px solid #aaa;padding:3px;'" : "";
        $h = "<table class='table table-bordered table-condensed rpt-table' ".($inline?"style='border-collapse:collapse;width:100%;font-size:12px'":"")."><thead><tr>
              <th $b>출발일</th><th $b>예약번호</th><th $b>구분</th><th $b>상품명</th><th $b>인원</th><th $b>받을돈(+)</th><th $b>줄돈(−)</th><th $b>메모</th><th $b>잔액</th></tr></thead><tbody>";
        $h .= "<tr class='subtotal'><td $b colspan='8'>기초잔액</td><td $b class='num'>".coopRptMoney($open,false)."</td></tr>";
        $bal = $open;
        foreach ($lines as $l) { $bal += $l['delta'];
            $h .= "<tr><td $b>{$l['d']}</td><td $b>{$l['reserveCode']}</td><td $b>{$l['kind']}</td><td $b>".htmlspecialchars($l['p_name'])."</td><td $b class='num'>".($l['p_cnt']?:'')."</td>"
                . "<td $b class='num'>".($l['delta']>0 ? coopRptMoney($l['delta']) : "")."</td><td $b class='num'>".($l['delta']<0 ? coopRptMoney(-$l['delta']) : "")."</td>"
                . "<td $b>".htmlspecialchars($l['p_memo'])."</td><td $b class='num'>".coopRptMoney($bal,false)."</td></tr>"; }
        $h .= "<tr class='total'><td $b colspan='8'>기말잔액 (＋받을돈 / −줄돈)</td><td $b class='num'>".coopRptMoney($close,false)."</td></tr></tbody></table>";
        return $h;
    }
    if ($comp && $mode == "mail") {
        $to = trim($_POST['mail_to']);
        if ($to == "") { Misc::jvAlert("받는 메일주소를 입력하세요."); }
        else {
            $body = "<div style='font-family:Arial,sans-serif'><h3>[푸른투어] 거래명세서 ".htmlspecialchars($comp['kor_name'])." $sdate ~ $edate</h3>"
                  . nl2br(htmlspecialchars(trim($_POST['mail_memo']))) . "<br/><br/>" . stmtTableHtml($open, $lines, $close, true)
                  . "<p style='font-size:11px;color:#666'>PLEASE MAKE THE CHECK or MONEY ORDER PAYABLE TO \"PRT AGENCY\".</p></div>";
            mailsend_k($to, "[푸른투어] 거래명세서 {$comp['kor_name']} $sdate~$edate", $body, "", "");
            mailsend_k('online@prttour.com', "[푸른투어] 거래명세서 {$comp['kor_name']} $sdate~$edate", $body, "", "");
            Misc::jvAlert("메일 발송 완료");
        }
    }

    coopRptHead("거래명세서");
?>
<form method="post" class="rpt-form" id="frm">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr>
  <td colspan="2" class="active text-center formHeader">업체</td>
  <td colspan="6"><select name="rand_id" class="form-control comp"><option value="">- 업체를 선택하세요 -</option><?=printCompanySelect($rand_id)?></select></td>
  <td colspan="2" class="active text-center formHeader">기간(출발일)</td>
  <td colspan="6"><div class="row"><div class="col-sm-5"><input type="date" name="sdate" class="form-control" value="<?=$sdate?>"></div>
      <div class="col-sm-1 text-center">~</div><div class="col-sm-5"><input type="date" name="edate" class="form-control" value="<?=$edate?>"></div></div></td>
 </tr>
 <tr><td colspan="2" class="active text-center formHeader">기초잔액 산정 시작</td>
  <td colspan="14"><div class="row"><div class="col-sm-3"><input type="date" name="bfrom" class="form-control" value="<?=$bfrom?>"></div>
      <div class="col-sm-9" style="padding-top:7px;font-size:11px;color:#666">이 날짜 이전의 미정산 잔액은 기초잔액에서 제외하고 참고로만 표시합니다 (기본: 해당 연도 1월 1일).</div></div></td></tr>
 <tr><?=coopRptBtnRow($comp ? "<button type='button' class='btn btn-default btn-sm' onclick=\"$('#mailbox').toggleClass('hidden')\">메일</button>" : "")?></tr>
</tbody></table>
<div id="mailbox" class="hidden no-print"><table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">받는 메일</td><td colspan="6"><input type="email" name="mail_to" class="form-control" placeholder="업체 이메일"></td>
     <td colspan="2" class="active text-center formHeader">메모</td><td colspan="4"><input type="text" name="mail_memo" class="form-control"></td>
     <td colspan="2" class="text-center"><button type="submit" name="mode" value="mail" class="btn btn-primary btn-sm" onclick="return confirm('명세서를 메일로 보낼까요?')">발송</button></td></tr>
</tbody></table></div>
</form>
<?php if ($comp) { ?>
<h4 class="text-center"><?=htmlspecialchars($comp['kor_name'])?> (<?=$rand_id?>) 거래명세서 <small><?=$sdate?> ~ <?=$edate?></small></h4>
<div class="row"><div class="col-sm-12">
 <table class="table table-condensed" style="width:auto;font-size:12px"><tr>
  <td>기초잔액 <b><?=coopRptMoney($open,false)?></b></td><td>+ 수금예정 <b><?=coopRptMoney($sumC,false)?></b></td><td>− 지급예정 <b><?=coopRptMoney($sumD,false)?></b></td>
  <td>− 입금 <b><?=coopRptMoney($sumPayIn,false)?></b></td><td>+ 지급 <b><?=coopRptMoney($sumPayOut,false)?></b></td><td>= 기말잔액 <b><?=coopRptMoney($close,false)?></b></td><td>예약 <?=$cnt?>건 / <?=$pcnt?>명</td>
 </tr></table>
 <?php if (round($openOld,2) != 0) echo "<p class='text-muted no-print' style='font-size:11px'>참고: $bfrom 이전 누적 미정산 잔액 <b>".coopRptMoney($openOld,false)."</b> 은 이 명세서에 포함하지 않았습니다. 포함하려면 '기초잔액 산정 시작'을 앞당기세요.</p>"; ?>
 <?=stmtTableHtml($open, $lines, $close)?>
</div></div>
<?php } ?>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $(".comp").chosen({}); });</script>
</body></html>
