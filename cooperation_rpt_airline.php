<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 50);

    /* 항공발권 정산 현황
     *  - rand_company.p_memo='항공발권' 행 (예약화면·업체별정산현황에서는 제외/혼재됨)
     *  - 발권처(part_id) × 월 : PNR 수, 판매금액 합(settle_memo 의 '발권합계:'), 항공수익(credit amt) / 손실(debit amt)
     *  - 발권처 클릭 시 PNR 별 상세
     *  - 옛 형식(debit 음수) 행은 부호를 정규화해서 집계 (정정 전까지 화면에서 보정)
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-5 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $detId  = coopRptParam("detId");
    $bw     = coopRptBaseWhere();
    $dcol   = "COALESCE(NULLIF(a.rand_date,'0000-00-00'), b.stDate)";   // 저장 시 rand_date = 항공 출발일
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));
    $ymList = coopRptMonthRange($fromYM, $toYM);
    $comps  = coopRptCompanies();

    $sumExpr = "CASE WHEN a.money_type='credit' THEN ABS(a.amt) ELSE -ABS(a.amt) END";   // 수익 +, 손실 −
    $saleExpr = "CAST(SUBSTRING_INDEX(a.settle_memo,'발권합계:',-1) AS DECIMAL(12,2))";
    $data = array(); $tot = array();
    $rst = mysql_query("SELECT a.part_id, DATE_FORMAT($dcol,'%Y-%m') ym, COUNT(*) n, COUNT(DISTINCT a.reserveCode) rev,
                               SUM($saleExpr) sale, SUM($sumExpr) profit, SUM(a.money_type='debit' AND a.amt<0) oldfmt
                        FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        WHERE $bw AND a.p_memo='항공발권' AND $dcol >= '$f' AND $dcol < '$t'
                        GROUP BY a.part_id, ym", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) { $data[$r['part_id']][$r['ym']] = $r;
        foreach (array('n','rev','sale','profit','oldfmt') as $k) $tot[$r['ym']][$k] = (isset($tot[$r['ym']][$k]) ? $tot[$r['ym']][$k] : 0) + $r[$k]; }
    uksort($data, function($a,$b) use ($data){ $sa=0; foreach($data[$a] as $v) $sa+=$v['sale']; $sb=0; foreach($data[$b] as $v) $sb+=$v['sale']; return $sb <=> $sa; });

    $det = array();
    if ($detId != "") {
        $rst = mysql_query("SELECT a.seq_no, a.reserveCode, $dcol d, b.p_name, a.money_type, a.amt, a.settle_memo, a.status, a.u_id,
                                   (SELECT COUNT(*) FROM rand_pay p WHERE p.seq_rand=a.seq_no) pays
                            FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                            WHERE $bw AND a.p_memo='항공발권' AND a.part_id='".mysql_real_escape_string($detId)."' AND $dcol >= '$f' AND $dcol < '$t'
                            ORDER BY d, a.seq_no", $dbConn);
        while ($rst && ($r = mysql_fetch_assoc($rst))) $det[] = $r;
    }

    $title = "항공발권 정산 현황 $fromYM ~ $toYM";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        if ($det) { foreach ($det as $r) { $pnr = explode(':', $r['settle_memo']); $rows[] = array($r['d'], $r['reserveCode'], $pnr[0], $r['p_name'], (float)substr(strrchr($r['settle_memo'],':'),1), $r['money_type']=='credit' ? abs($r['amt']) : -abs($r['amt']), trim($r['status']), $r['pays'], $r['u_id']); }
            coopRptExcel("airline_{$detId}_{$fromYM}_{$toYM}.xlsx", "항공발권 상세 $detId", array('출발일','예약번호','PNR','상품','판매금액','항공수익','상태','입금기록','입력자'), $rows, array(4,5,7)); }
        $hdr = array('발권처','업체명'); foreach ($ymList as $ym) { $hdr[] = "$ym PNR"; $hdr[] = "$ym 판매"; $hdr[] = "$ym 수익"; } $hdr[] = '판매 합계'; $hdr[] = '수익 합계';
        foreach ($data as $pid => $v) { $row = array($pid, isset($comps[$pid]) ? $comps[$pid]['kor_name'] : ''); $ts=$tp=0; foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'sale'=>0,'profit'=>0); $row[] = $m['n']; $row[] = round($m['sale'],2); $row[] = round($m['profit'],2); $ts += $m['sale']; $tp += $m['profit']; } $row[] = round($ts,2); $row[] = round($tp,2); $rows[] = $row; }
        coopRptExcel("airline_{$fromYM}_{$toYM}.xlsx", $title, $hdr, $rows, range(2, count($ymList)*3+3));
    }
    coopRptHead("항공발권 정산 현황");
?>
<form method="post" class="rpt-form">
<input type="hidden" name="detId" value="<?=htmlspecialchars($detId)?>">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기간(항공출발월)</td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <thead><tr><th rowspan="2">발권처</th><?php foreach ($ymList as $ym) echo "<th colspan='3'>$ym</th>"; ?><th colspan="3">합계</th></tr>
        <tr><?php for ($i=0;$i<=count($ymList);$i++) echo "<th>PNR</th><th>판매</th><th>수익</th>"; ?></tr></thead><tbody>
 <?php foreach ($data as $pid => $v) { $tn=$ts=$tp=$old=0; ?>
  <tr <?=$pid==$detId?"style='background:#D4EFDF'":""?>><td><a href="?division=5&pdx=4&sub=50&fromYM=<?=$fromYM?>&toYM=<?=$toYM?>&detId=<?=$pid?>"><?=$pid?></a> <?=htmlspecialchars(isset($comps[$pid]) ? $comps[$pid]['kor_name'] : '')?></td>
   <?php foreach ($ymList as $ym) { $m = isset($v[$ym]) ? $v[$ym] : array('n'=>0,'sale'=>0,'profit'=>0,'oldfmt'=>0); $tn+=$m['n']; $ts+=$m['sale']; $tp+=$m['profit']; $old+=$m['oldfmt']; echo "<td class='num'>".($m['n']?:'')."</td>".coopRptNumTd($m['sale']).coopRptNumTd($m['profit']); } ?>
   <td class="num"><b><?=$tn?></b><?=$old ? " <small class='rpt-neg' title='옛 형식(debit 음수) 행 — 예약 재저장 시 정정됨'>($old)</small>" : ""?></td><?=coopRptNumTd($ts,false,'subtotal')?><?=coopRptNumTd($tp,false,'subtotal')?></tr>
 <?php } ?>
 </tbody><tfoot><tr class="total"><td>합계</td><?php $gn=$gs=$gp=0; foreach ($ymList as $ym) { $m = isset($tot[$ym]) ? $tot[$ym] : array('n'=>0,'sale'=>0,'profit'=>0); $gn+=$m['n']; $gs+=$m['sale']; $gp+=$m['profit']; echo "<td class='num'>".($m['n']?:'')."</td>".coopRptNumTd($m['sale']).coopRptNumTd($m['profit']); } ?><td class="num"><?=$gn?></td><?=coopRptNumTd($gs,false)?><?=coopRptNumTd($gp,false)?></tr></tfoot>
</table>
<?php if ($det) { ?>
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <caption><b><?=$detId?> PNR 상세</b> (<?=count($det)?>건)</caption>
 <thead><tr><th>출발일</th><th>예약번호</th><th>PNR</th><th>상품</th><th>판매금액</th><th>항공수익</th><th>상태</th><th>입금기록</th><th>입력자</th></tr></thead><tbody>
 <?php foreach ($det as $r) { $pnr = explode(':', $r['settle_memo']); $profit = $r['money_type']=='credit' ? abs($r['amt']) : -abs($r['amt']); $isOld = ($r['money_type']=='debit' && $r['amt']<0); ?>
  <tr><td><?=$r['d']?></td><td><a href="base_reservation_m.php?estimateCode=<?=$r['reserveCode']?>&division=3&pdx=2&sub=15" target="_blank"><?=$r['reserveCode']?></a></td><td><?=htmlspecialchars($pnr[0])?></td><td><?=strip_tags($r['p_name'])?></td><?=coopRptNumTd((float)substr(strrchr($r['settle_memo'],':'),1))?><?=coopRptNumTd($profit,false)?><td><?=trim($r['status'])?><?=$isOld?" <small class='rpt-neg'>옛형식</small>":""?></td><td class="num"><?=$r['pays']?></td><td><?=$r['u_id']?></td></tr>
 <?php } ?>
 </tbody></table>
<?php } ?>
<p class="text-muted" style="font-size:11px">판매금액 = 발권 저장 시 기록된 '발권합계'. 수익 = 항공수익(+) / 손실(−). 빨간 괄호 숫자는 옛 형식(지급·음수)으로 저장된 행 수이며, 해당 예약을 다시 저장하면 자동 정정됩니다.</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
