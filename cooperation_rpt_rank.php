<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 45);

    /* 업체 순위 / 연도 비교
     *  - 선택 연도 vs 전년: 업체별 수금예정·지급예정·거래액(수금+지급)·예약건수, 증감
     *  - 거래액 상위 N 정렬, 월별 추이(선택 연도)
     */
    $year = (int)coopRptParam("year", date("Y")); if ($year < 2015 || $year > 2100) $year = (int)date("Y");
    $basedate = coopRptParam("basedate", "1");
    $topN = max(5, min(300, (int)coopRptParam("topN", "30")));
    $dcol = coopRptDateCol($basedate);
    $bw   = coopRptBaseWhere() . " AND b.rev_status!='READY' ";
    $comps = coopRptCompanies();

    function rankYear($y, $dcol, $bw) {
        global $dbConn; $out = array();
        $rst = mysql_query("SELECT a.part_id, COUNT(DISTINCT a.reserveCode) cnt, SUM(CASE WHEN a.money_type='credit' THEN a.amt ELSE 0 END) c, SUM(CASE WHEN a.money_type='debit' THEN a.amt ELSE 0 END) d
                            FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                            WHERE $bw AND $dcol >= '$y-01-01' AND $dcol < '".($y+1)."-01-01' GROUP BY a.part_id", $dbConn);
        while ($rst && ($r = mysql_fetch_assoc($rst))) $out[$r['part_id']] = $r;
        return $out;
    }
    $cur = rankYear($year, $dcol, $bw); $prev = rankYear($year-1, $dcol, $bw);
    $monthly = array();
    $rst = mysql_query("SELECT a.part_id, MONTH($dcol) m, SUM(a.amt) s FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode
                        WHERE $bw AND $dcol >= '$year-01-01' AND $dcol < '".($year+1)."-01-01' GROUP BY a.part_id, m", $dbConn);
    while ($rst && ($r = mysql_fetch_assoc($rst))) $monthly[$r['part_id']][(int)$r['m']] = $r['s'];

    $all = array_unique(array_merge(array_keys($cur), array_keys($prev)));
    $rows = array();
    foreach ($all as $pid) {
        $c = isset($cur[$pid]) ? $cur[$pid] : array('cnt'=>0,'c'=>0,'d'=>0); $p = isset($prev[$pid]) ? $prev[$pid] : array('cnt'=>0,'c'=>0,'d'=>0);
        $v = $c['c']+$c['d']; $pv = $p['c']+$p['d'];
        if ($v == 0 && $pv == 0) continue;
        $rows[] = array('pid'=>$pid, 'name'=>isset($comps[$pid]) ? $comps[$pid]['kor_name'] : '', 'cnt'=>$c['cnt'], 'c'=>$c['c'], 'd'=>$c['d'], 'vol'=>$v, 'pcnt'=>$p['cnt'], 'pvol'=>$pv, 'diff'=>$v-$pv, 'pct'=>$pv ? ($v-$pv)/$pv*100 : null);
    }
    usort($rows, function($a,$b){ return $b['vol'] <=> $a['vol']; });
    $rows = array_slice($rows, 0, $topN);

    $title = "업체 순위 $year (전년 대비, ".($basedate=="2"?"판매월":"출발월")." 기준, 거래액 상위 $topN)";
    if (coopRptParam("excel") == "1") {
        $x = array(); $i = 1;
        foreach ($rows as $r) { $row = array($i++, $r['pid'], $r['name'], $r['cnt'], round($r['c'],2), round($r['d'],2), round($r['vol'],2), $r['pcnt'], round($r['pvol'],2), round($r['diff'],2), $r['pct'] === null ? '' : round($r['pct'],1));
            for ($m=1;$m<=12;$m++) $row[] = isset($monthly[$r['pid']][$m]) ? round($monthly[$r['pid']][$m],2) : 0; $x[] = $row; }
        $hdr = array('순위','업체코드','업체명',"$year 건수","$year 수금예정","$year 지급예정","$year 거래액",($year-1)." 건수",($year-1)." 거래액",'증감','증감%'); for ($m=1;$m<=12;$m++) $hdr[] = "{$m}월";
        coopRptExcel("rank_$year.xlsx", $title, $hdr, $x, array_merge(range(3,10), range(11,22)));
    }
    coopRptHead("업체 순위 / 연도 비교");
?>
<form method="post" class="rpt-form">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader"><select name="basedate" class="form-control"><option value="1" <?=$basedate!="2"?"selected":""?>>출발 기준월</option><option value="2" <?=$basedate=="2"?"selected":""?>>판매 기준월</option></select></td>
  <td colspan="2" class="active text-center formHeader">연도</td><td colspan="3"><input type="number" name="year" class="form-control" value="<?=$year?>" min="2015" max="2100"></td>
  <td colspan="2" class="active text-center formHeader">상위</td><td colspan="3"><input type="number" name="topN" class="form-control" value="<?=$topN?>" min="5" max="300"></td><td colspan="4"></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<div class="tableFixHead" style="overflow:auto;height:650px">
<table class="table table-bordered table-condensed rpt-table" style="font-size:11px">
 <thead><tr><th rowspan="2">#</th><th rowspan="2">업체</th><th colspan="4"><?=$year?></th><th colspan="2"><?=$year-1?></th><th colspan="2">증감</th><th colspan="12"><?=$year?> 월별 거래액</th></tr>
 <tr><th>건수</th><th>수금예정</th><th>지급예정</th><th>거래액</th><th>건수</th><th>거래액</th><th>금액</th><th>%</th><?php for ($m=1;$m<=12;$m++) echo "<th>{$m}</th>"; ?></tr></thead><tbody>
 <?php $i=1; foreach ($rows as $r) { ?>
  <tr><td class="num"><?=$i++?></td><td><a href="cooperation_cal_list2.php?division=6&pdx=4&sub=10&rand_id=<?=$r['pid']?>&stm=<?=$year?>-01&EndYMD=<?=$year?>-12&flag=<?=$basedate?>" target="_blank"><?=$r['pid']?></a> <?=htmlspecialchars($r['name'])?></td>
   <td class="num"><?=$r['cnt']?></td><?=coopRptNumTd($r['c'])?><?=coopRptNumTd($r['d'])?><?=coopRptNumTd($r['vol'],false,'subtotal')?><td class="num"><?=$r['pcnt']?:''?></td><?=coopRptNumTd($r['pvol'])?><?=coopRptNumTd($r['diff'])?><td class="num <?=$r['pct']<0?'rpt-neg':''?>"><?=$r['pct']===null?'신규':number_format($r['pct'],1).'%'?></td>
   <?php for ($m=1;$m<=12;$m++) echo coopRptNumTd(isset($monthly[$r['pid']][$m]) ? $monthly[$r['pid']][$m] : 0); ?></tr>
 <?php } ?>
 </tbody></table></div>
<p class="text-muted" style="font-size:11px">거래액 = 수금예정 + 지급예정 (업체와 주고받은 금액 규모). 가예약·취소 제외.</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
</body></html>
