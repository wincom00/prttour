<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 55);

    /* 정산 이력 로그
     *  - rand_pay 기록을 시간순(wdate)으로: 누가·언제·어느 업체·어느 예약·얼마·결제방법·메모
     *  - 업체금액 행(rand_company)의 settle_memo 도 함께 표시
     *  - 필터: 기간(기록일), 업체, 처리자, 예약번호
     */
    $sdate  = coopRptYMD(coopRptParam("sdate"), date("Y-m-d", strtotime("-30 days")));
    $edate  = coopRptYMD(coopRptParam("edate"), date("Y-m-d"));
    $rand_id = coopRptParam("rand_id");
    $uid    = coopRptParam("uid");
    $rev    = coopRptParam("rev");
    $comps  = coopRptCompanies(); $names = coopRptStaffNames();

    $w = " p.wdate >= '$sdate' AND p.wdate < DATE_ADD('$edate', INTERVAL 1 DAY) ";
    if ($rand_id != "") $w .= " AND p.rand_id='".mysql_real_escape_string($rand_id)."'";
    if ($uid != "")     $w .= " AND p.u_id='".mysql_real_escape_string($uid)."'";
    if ($rev != "")     $w .= " AND p.reserveCode LIKE '%".mysql_real_escape_string($rev)."%'";

    $rows = array();
    $rst = mysql_query("SELECT p.seq_no, p.wdate, p.u_id, p.rand_id, p.reserveCode, p.payment, p.trans_type, p.pay_method, p.tr_bank, p.tr_date, p.set_memo, p.seq_rand,
                               a.amt rc_amt, a.money_type rc_type, a.status rc_status, a.settle_memo rc_memo, b.p_name, b.stDate, b.rev_status
                        FROM rand_pay p
                        LEFT JOIN rand_company a ON a.seq_no=p.seq_rand
                        LEFT JOIN reserve_info b ON b.reserveCode=p.reserveCode AND b.parent='MAIN'
                        WHERE $w ORDER BY p.wdate DESC, p.seq_no DESC LIMIT 3000", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $rows[] = $r;

    $title = "정산 이력 $sdate ~ $edate" . ($rand_id ? " / $rand_id" : "") . ($uid ? " / $uid" : "");
    if (coopRptParam("excel") == "1") {
        $x = array();
        foreach ($rows as $r) $x[] = array($r['wdate'], (isset($names[$r['u_id']]) ? $names[$r['u_id']] : '')." ({$r['u_id']})", $r['rand_id'], $r['reserveCode'], $r['stDate'], round($r['payment'],2), coopRptPayMethodLabel($r['pay_method']), coopRptBankLabel($r['tr_bank']), $r['tr_date'], $r['set_memo'], $r['rc_amt'], trim($r['rc_status']), $r['rc_memo'], $r['rev_status']);
        coopRptExcel("history_{$sdate}_{$edate}.xlsx", $title, array('기록일시','처리자','업체','예약번호','출발일','금액(+입금/−지급)','결제방법','은행','거래일','메모','업체금액','행상태','행메모','예약상태'), $x, array(5,10));
    }
    coopRptHead("정산 이력");
?>
<form method="post" class="rpt-form">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기록일</td>
  <td colspan="4"><div class="row"><div class="col-sm-5"><input type="date" name="sdate" class="form-control" value="<?=$sdate?>"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-5"><input type="date" name="edate" class="form-control" value="<?=$edate?>"></div></div></td>
  <td colspan="2" class="active text-center formHeader">업체</td><td colspan="4"><select name="rand_id" class="form-control comp"><option value="">전체</option><?=printCompanySelect($rand_id)?></select></td>
  <td colspan="1" class="active text-center formHeader">처리자</td><td colspan="1"><input type="text" name="uid" class="form-control" value="<?=htmlspecialchars($uid)?>" placeholder="userid"></td>
  <td colspan="1" class="active text-center formHeader">예약번호</td><td colspan="1"><input type="text" name="rev" class="form-control" value="<?=htmlspecialchars($rev)?>"></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?> <small>(<?=count($rows)?>건<?=count($rows)>=3000?", 최대 3000건까지 표시":""?>)</small></h4>
<table class="table table-bordered table-condensed table-striped rpt-table js-hist" style="font-size:11px">
 <thead><tr><th>기록일시</th><th>처리자</th><th>업체</th><th>예약번호 / 출발일</th><th>입금</th><th>지급</th><th>결제/은행/거래일</th><th>메모</th><th>업체금액행</th></tr></thead><tbody>
 <?php foreach ($rows as $r) { $orphan = ($r['seq_rand'] > 0 && $r['rc_amt'] === null); ?>
  <tr><td><?=$r['wdate']?></td><td><?=htmlspecialchars(isset($names[$r['u_id']]) ? $names[$r['u_id']] : '')?> <small><?=$r['u_id']?></small></td>
   <td><?=$r['rand_id']?><br><small><?=htmlspecialchars(isset($comps[$r['rand_id']]) ? $comps[$r['rand_id']]['kor_name'] : '')?></small></td>
   <td><a href="base_reservation_m.php?estimateCode=<?=$r['reserveCode']?>&division=3&pdx=2&sub=15" target="_blank"><?=$r['reserveCode']?></a><br><small><?=$r['stDate']?> <?=$r['rev_status']=='CANCEL'?"<span class='rpt-neg'>CANCEL</span>":""?></small></td>
   <?=coopRptNumTd(max($r['payment'],0))?><?=coopRptNumTd(max(-$r['payment'],0))?>
   <td><?=coopRptPayMethodLabel($r['pay_method'])?> / <?=coopRptBankLabel($r['tr_bank'])?><br><small><?=$r['tr_date']?></small></td>
   <td><?=htmlspecialchars($r['set_memo'])?></td>
   <td><?php if ($orphan) echo "<span class='rpt-neg'>행 없음 (고아)</span>"; elseif ($r['rc_amt'] !== null) echo ($r['rc_type']=='credit'?'수금 ':'지급 ').coopRptMoney($r['rc_amt'],false)." <small>".trim($r['rc_status'])."</small><br><small>".htmlspecialchars($r['rc_memo'])."</small>"; else echo "<small class='text-muted'>미연결</small>"; ?></td></tr>
 <?php } ?>
 </tbody></table>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $(".comp").chosen({}); });</script>
</body></html>
