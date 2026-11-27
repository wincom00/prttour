<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 30);

    /* 정산 처리자별 실적 (월별)
     *  - 정산: rand_pay.u_id (입금/지급 기록한 직원) × 거래일 월 → 건수·입금·지급
     *  - 입력: rand_company.u_id (예약 저장 시 업체금액 입력한 직원) × 등록월 → 건수·수금예정·지급예정
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-5 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $bw     = coopRptBaseWhere();
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));
    $ymList = coopRptMonthRange($fromYM, $toYM);
    $names  = coopRptStaffNames();

    $settle = array();
    $rst = mysql_query("SELECT p.u_id, DATE_FORMAT(p.wdate,'%Y-%m') ym, COUNT(*) n,
                               SUM(CASE WHEN p.payment>0 THEN p.payment ELSE 0 END) inflow, SUM(CASE WHEN p.payment<0 THEN -p.payment ELSE 0 END) outflow
                        FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                        WHERE $bw AND p.payment<>0 AND p.wdate >= '$f' AND p.wdate < '$t'
                        GROUP BY p.u_id, ym", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $settle[$r['u_id']][$r['ym']] = $r;

    $input = array();
    $rst = mysql_query("SELECT a.u_id, DATE_FORMAT(a.wdate,'%Y-%m') ym, COUNT(*) n,
                               SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE 0 END) c, SUM(CASE WHEN a.money_type='debit' THEN a.amt ELSE 0 END) d,
                               SUM(a.amt=0) zero
                        FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        WHERE $bw AND a.p_memo!='항공발권' AND a.wdate >= '$f' AND a.wdate < '$t'
                        GROUP BY a.u_id, ym", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $input[$r['u_id']][$r['ym']] = $r;
    ksort($settle); ksort($input);

    $title = "정산 처리자별 실적 $fromYM ~ $toYM";
    if (coopRptParam("excel") == "1") {
        $rows = array(array('[정산 처리]')); $hdr = array('직원');
        foreach ($ymList as $ym) { $hdr[] = "$ym 건수"; $hdr[] = "$ym 입금"; $hdr[] = "$ym 지급"; }
        foreach ($settle as $u => $v) { $row = array((isset($names[$u]) ? $names[$u] : '')." ($u)"); foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'inflow'=>0,'outflow'=>0); $row[] = $m['n']; $row[] = round($m['inflow'],2); $row[] = round($m['outflow'],2); } $rows[] = $row; }
        $rows[] = array('[업체금액 입력] (건수 / 수금예정 / 지급예정)');
        foreach ($input as $u => $v) { $row = array((isset($names[$u]) ? $names[$u] : '')." ($u)"); foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'c'=>0,'d'=>0); $row[] = $m['n']; $row[] = round($m['c'],2); $row[] = round($m['d'],2); } $rows[] = $row; }
        coopRptExcel("staff_{$fromYM}_{$toYM}.xlsx", $title, $hdr, $rows, range(1, count($ymList)*3));
    }
    coopRptHead("정산 처리자별 실적");
?>
<form method="post" class="rpt-form">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기간(처리일)</td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <caption><b>정산 처리 (입금/지급 기록)</b> — 건수 / 입금 / 지급</caption>
 <thead><tr><th rowspan="2">직원</th><?php foreach ($ymList as $ym) echo "<th colspan='3'>$ym</th>"; ?><th colspan="3">합계</th></tr>
        <tr><?php for ($i=0;$i<=count($ymList);$i++) echo "<th>건</th><th>입금</th><th>지급</th>"; ?></tr></thead><tbody>
 <?php foreach ($settle as $u => $v) { $tn=$ti=$to=0; echo "<tr><td>".htmlspecialchars(isset($names[$u]) ? $names[$u] : '')." <small>($u)</small></td>";
    foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'inflow'=>0,'outflow'=>0); $tn+=$m['n']; $ti+=$m['inflow']; $to+=$m['outflow']; echo "<td class='num'>".($m['n']?:'')."</td>".coopRptNumTd($m['inflow']).coopRptNumTd($m['outflow']); }
    echo "<td class='num'><b>$tn</b></td>".coopRptNumTd($ti,false,'subtotal').coopRptNumTd($to,false,'subtotal')."</tr>"; } ?>
 </tbody></table>
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <caption><b>업체금액 입력 (예약 저장 시)</b> — 건수 / 수금예정 / 지급예정 &nbsp;<span class="text-muted">괄호 = 금액 0 으로 입력된 건수</span></caption>
 <thead><tr><th rowspan="2">직원</th><?php foreach ($ymList as $ym) echo "<th colspan='3'>$ym</th>"; ?><th colspan="3">합계</th></tr>
        <tr><?php for ($i=0;$i<=count($ymList);$i++) echo "<th>건</th><th>수금</th><th>지급</th>"; ?></tr></thead><tbody>
 <?php foreach ($input as $u => $v) { $tn=$tc=$td=$tz=0; echo "<tr><td>".htmlspecialchars(isset($names[$u]) ? $names[$u] : '')." <small>($u)</small></td>";
    foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'c'=>0,'d'=>0,'zero'=>0); $tn+=$m['n']; $tc+=$m['c']; $td+=$m['d']; $tz+=$m['zero']; echo "<td class='num'>".($m['n'] ? $m['n'].($m['zero'] ? " <small class='text-muted'>({$m['zero']})</small>" : "") : '')."</td>".coopRptNumTd($m['c']).coopRptNumTd($m['d']); }
    echo "<td class='num'><b>$tn</b>".($tz ? " <small class='text-muted'>($tz)</small>" : "")."</td>".coopRptNumTd($tc,false,'subtotal').coopRptNumTd($td,false,'subtotal')."</tr>"; } ?>
 </tbody></table>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
