<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 20);

    /* 입금/지급 현금흐름 (실제 거래일 rand_pay.tr_date 기준)
     *  - list1 은 예약 출발월 기준 → 돈이 실제 움직인 달은 여기서만 보임
     *  - 월별: 입금(+), 지급(−), 순액, 건수 / 선택 월 클릭 시 일별·업체별 상세
     *  - tr_date 가 비어있는 옛 기록은 wdate(기록일) 로 대체
     */
    $fromYM = coopRptYM(coopRptParam("fromYM"), date("Y-m", strtotime("-11 months")));
    $toYM   = coopRptYM(coopRptParam("toYM"), date("Y-m"));
    $detYM  = coopRptParam("detYM");
    $bw     = coopRptBaseWhere();
    $dcol   = "COALESCE(NULLIF(p.tr_date,'0000-00-00'), DATE(p.wdate))";
    $f = mysql_real_escape_string($fromYM)."-01"; $t = date("Y-m-d", strtotime(mysql_real_escape_string($toYM)."-01 +1 month"));

    $months = array();
    $rst = mysql_query("SELECT DATE_FORMAT($dcol,'%Y-%m') ym,
                               SUM(CASE WHEN p.payment>0 THEN p.payment ELSE 0 END) inflow,
                               SUM(CASE WHEN p.payment<0 THEN -p.payment ELSE 0 END) outflow,
                               COUNT(*) n, COUNT(DISTINCT p.rand_id) comps
                        FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                        WHERE $bw AND p.payment<>0 AND $dcol >= '$f' AND $dcol < '$t'
                        GROUP BY ym ORDER BY ym", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $months[$r['ym']] = $r;
    $ymList = coopRptMonthRange($fromYM, $toYM);

    $det = array(); $comps = coopRptCompanies();
    if (preg_match('/^\d{4}-\d{2}$/', $detYM)) {
        $rst = mysql_query("SELECT $dcol d, p.rand_id, p.reserveCode, p.payment, p.pay_method, p.tr_bank, p.set_memo, p.u_id
                            FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode
                            WHERE $bw AND p.payment<>0 AND DATE_FORMAT($dcol,'%Y-%m')='".mysql_real_escape_string($detYM)."'
                            ORDER BY d, p.rand_id, p.seq_no", $dbConn);
        while ($rst && ($r = mysql_fetch_assoc($rst))) $det[] = $r;
    }

    $title = "업체 입금/지급 현금흐름 $fromYM ~ $toYM";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        if ($det) {
            foreach ($det as $r) $rows[] = array($r['d'], $r['rand_id'], isset($comps[$r['rand_id']]) ? $comps[$r['rand_id']]['kor_name'] : '', $r['reserveCode'], $r['payment']>0?$r['payment']:'', $r['payment']<0?-$r['payment']:'', coopRptPayMethodLabel($r['pay_method']), coopRptBankLabel($r['tr_bank']), $r['set_memo'], $r['u_id']);
            coopRptExcel("cashflow_detail_$detYM.xlsx", "현금흐름 상세 $detYM", array('거래일','업체코드','업체명','예약번호','입금','지급','결제방법','은행','메모','처리자'), $rows, array(4,5));
        }
        foreach ($ymList as $ym) { $m = isset($months[$ym]) ? $months[$ym] : array('inflow'=>0,'outflow'=>0,'n'=>0,'comps'=>0); $rows[] = array($ym, round($m['inflow'],2), round($m['outflow'],2), round($m['inflow']-$m['outflow'],2), $m['n'], $m['comps']); }
        coopRptExcel("cashflow_{$fromYM}_{$toYM}.xlsx", $title, array('월','입금','지급','순액','건수','업체수'), $rows, array(1,2,3,4,5));
    }

    coopRptHead("입금/지급 현금흐름");
?>
<form method="post" class="rpt-form">
<input type="hidden" name="detYM" value="<?=htmlspecialchars($detYM)?>">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기간(거래일)</td>
  <td colspan="14"><div class="row"><div class="col-sm-2"><input type="text" name="fromYM" class="form-control ym" value="<?=$fromYM?>" autocomplete="off"></div><div class="col-sm-1 text-center">~</div><div class="col-sm-2"><input type="text" name="toYM" class="form-control ym" value="<?=$toYM?>" autocomplete="off"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<div class="row"><div class="col-sm-6">
<table class="table table-bordered table-condensed rpt-table">
 <thead><tr><th>월</th><th>입금(+)</th><th>지급(−)</th><th>순액</th><th>건수</th><th>업체수</th></tr></thead><tbody>
 <?php $ti=$to=$tn=0; foreach ($ymList as $ym) { $m = isset($months[$ym]) ? $months[$ym] : array('inflow'=>0,'outflow'=>0,'n'=>0,'comps'=>0); $ti+=$m['inflow']; $to+=$m['outflow']; $tn+=$m['n']; ?>
  <tr <?=$ym==$detYM?"style='background:#D4EFDF'":""?>><td><a href="?division=5&pdx=4&sub=20&fromYM=<?=$fromYM?>&toYM=<?=$toYM?>&detYM=<?=$ym?>"><?=$ym?></a></td><?=coopRptNumTd($m['inflow'])?><?=coopRptNumTd($m['outflow'])?><?=coopRptNumTd($m['inflow']-$m['outflow'])?><td class="num"><?=$m['n']?:''?></td><td class="num"><?=$m['comps']?:''?></td></tr>
 <?php } ?>
 </tbody><tfoot><tr class="total"><td>합계</td><?=coopRptNumTd($ti,false)?><?=coopRptNumTd($to,false)?><?=coopRptNumTd($ti-$to,false)?><td class="num"><?=$tn?></td><td></td></tr></tfoot>
</table></div>
<div class="col-sm-6">
<?php if ($det) { ?>
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <caption><b><?=$detYM?> 거래 상세</b> (<?=count($det)?>건)</caption>
 <thead><tr><th>거래일</th><th>업체</th><th>예약번호</th><th>입금</th><th>지급</th><th>결제/은행</th><th>처리자</th></tr></thead><tbody>
 <?php foreach ($det as $r) { ?><tr><td><?=$r['d']?></td><td><?=$r['rand_id']?></td><td><a href="base_reservation_m.php?estimateCode=<?=$r['reserveCode']?>&division=3&pdx=2&sub=15" target="_blank"><?=$r['reserveCode']?></a></td><?=coopRptNumTd(max($r['payment'],0))?><?=coopRptNumTd(max(-$r['payment'],0))?><td><?=coopRptPayMethodLabel($r['pay_method'])?> / <?=coopRptBankLabel($r['tr_bank'])?></td><td><?=$r['u_id']?></td></tr><?php } ?>
 </tbody></table>
<?php } else echo "<p class='text-muted'>왼쪽 표에서 월을 클릭하면 거래 상세가 나옵니다.</p>"; ?>
</div></div>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
<script>$(function(){ $('.ym').datepicker({format:"yyyy-mm",viewMode:"months",minViewMode:"months",autoclose:true}); });</script>
</body></html>
