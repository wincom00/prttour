<?php
    include "include/header.php";
    include "include/coop_rpt_inc.php";
    coopRptAuth(5, 4, 60);

    /* 데이터 품질 점검표 (운영용)
     *  - 업체정산 수치가 안 맞는 원인이 되는 유형을 상시 조회. 조회만 하고 고치지 않음.
     *  - 각 항목: 건수·금액 요약 → 클릭 시 예약별 목록 (최대 500건)
     */
    $since = coopRptYMD(coopRptParam("since"), date("Y-01-01"));
    $show  = coopRptParam("show");
    $bw    = coopRptBaseWhere();
    $s     = mysql_real_escape_string($since);

    $checks = array(
        'orphan' => array('고아 입금기록', '입금기록(rand_pay)의 seq_rand 가 가리키는 업체금액 행이 삭제됨. 요약 잔액에는 더해지고 상세에서는 안 보임.',
            "SELECT p.rand_id, p.reserveCode, p.payment amt, p.wdate d, p.set_memo memo FROM rand_pay p WHERE p.payment<>0 AND p.seq_rand>0 AND p.wdate>='$s' AND NOT EXISTS (SELECT 1 FROM rand_company a WHERE a.seq_no=p.seq_rand)"),
        'dup' => array('중복 입금 의심', '같은 예약·업체·금액의 입금기록이 2건 이상 (같은 날).',
            "SELECT p.rand_id, p.reserveCode, p.payment amt, MAX(p.wdate) d, CONCAT(COUNT(*),'건') memo FROM rand_pay p WHERE p.payment<>0 AND p.wdate>='$s' GROUP BY p.rand_id, p.reserveCode, p.payment, DATE(p.wdate) HAVING COUNT(*)>1"),
        'over' => array('초과 결제', '업체금액 행에 묶인 입금 합이 행 금액보다 큼.',
            "SELECT a.part_id rand_id, a.reserveCode, ABS(SUM(p.payment))-a.amt amt, MAX(p.wdate) d, CONCAT('행 ',a.amt,' / 입금 ',ABS(SUM(p.payment))) memo FROM rand_company a JOIN rand_pay p ON p.seq_rand=a.seq_no WHERE a.wdate>='$s' GROUP BY a.seq_no, a.part_id, a.reserveCode, a.amt HAVING ABS(SUM(p.payment)) > a.amt + 0.01"),
        'negdebit' => array('옛 형식 항공행 (지급·음수)', "money_type='debit' 인데 금액이 음수. 부호가 뒤집혀 집계됨. 예약 재저장 시 자동 정정.",
            "SELECT a.part_id rand_id, a.reserveCode, a.amt, a.wdate d, a.settle_memo memo FROM rand_company a WHERE a.money_type='debit' AND a.amt<0 AND a.wdate>='$s'"),
        'cancelpay' => array('취소 예약에 남은 입금', '예약이 CANCEL 인데 입금/지급 기록이 있음. 환수 필요 여부 확인.',
            "SELECT p.rand_id, p.reserveCode, p.payment amt, p.wdate d, p.set_memo memo FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode AND b.parent='MAIN' WHERE b.rev_status='CANCEL' AND p.payment<>0 AND p.wdate>='$s'"),
        'donenopay' => array('정산완료인데 입금기록 없음', '상태는 SETTLEDONE 인데 rand_pay 가 없음 (일괄정산 외 경로로 상태만 바뀜).',
            "SELECT a.part_id rand_id, a.reserveCode, a.amt, a.wdate d, a.settle_memo memo FROM rand_company a WHERE a.status='SETTLEDONE' AND a.amt<>0 AND a.wdate>='$s' AND NOT EXISTS (SELECT 1 FROM rand_pay p WHERE p.seq_rand=a.seq_no)"),
        'zeroamt' => array('금액 0 업체행', '업체는 걸려 있는데 수금/지급 금액이 0. 요약에 건수만 보이고 금액이 안 보이는 원인.',
            "SELECT a.part_id rand_id, a.reserveCode, 0 amt, a.wdate d, CONCAT(a.money_type,' / ',a.u_id) memo FROM rand_company a JOIN reserve_info b ON b.reserveCode=a.reserveCode WHERE $bw AND a.amt=0 AND a.p_memo!='항공발권' AND a.wdate>='$s'"),
        'badstatus' => array('상태값 오염', "rand_company.status 가 READY/SETTLEDONE/DONE 이외의 값(메모 문자열 등).",
            "SELECT a.part_id rand_id, a.reserveCode, a.amt, a.wdate d, a.status memo FROM rand_company a WHERE TRIM(a.status) NOT IN ('READY','SETTLEDONE','DONE','') AND a.wdate>='$s'"),
        'unlinked' => array('행 미연결 입금 (seq_rand 0/1)', '입금기록이 어느 업체금액 행에도 묶이지 않음 (옛 저장 방식). 잔액 계산엔 포함되지만 행별 정산상태와 안 맞을 수 있음.',
            "SELECT p.rand_id, p.reserveCode, p.payment amt, p.wdate d, p.set_memo memo FROM rand_pay p WHERE p.payment<>0 AND (p.seq_rand IS NULL OR p.seq_rand IN (0,1)) AND p.wdate>='$s'"),
        'readypay' => array('가예약에 입금기록', "예약이 READY(가예약)인데 입금/지급이 기록됨.",
            "SELECT p.rand_id, p.reserveCode, p.payment amt, p.wdate d, p.set_memo memo FROM rand_pay p JOIN reserve_info b ON b.reserveCode=p.reserveCode AND b.parent='MAIN' WHERE b.rev_status='READY' AND p.payment<>0 AND p.wdate>='$s'"),
    );

    $summary = array();
    foreach ($checks as $k => $c) {
        $r = mysql_fetch_assoc(mysql_query("SELECT COUNT(*) n, COALESCE(SUM(t.amt),0) s FROM ({$c[2]}) t", $dbConn));
        $summary[$k] = $r ? $r : array('n'=>0,'s'=>0);
    }
    $det = array();
    if (isset($checks[$show])) { $rst = mysql_query($checks[$show][2]." ORDER BY d DESC LIMIT 500", $dbConn); while ($rst && ($r = mysql_fetch_assoc($rst))) $det[] = $r; }

    $title = "업체정산 데이터 품질 점검 (기록일 $since 이후)";
    if (coopRptParam("excel") == "1") {
        $rows = array();
        if ($det) { foreach ($det as $r) $rows[] = array($r['rand_id'], $r['reserveCode'], round($r['amt'],2), $r['d'], $r['memo']);
            coopRptExcel("quality_{$show}_$since.xlsx", $checks[$show][0], array('업체','예약번호','금액','일시','메모'), $rows, array(2)); }
        foreach ($checks as $k => $c) $rows[] = array($c[0], $summary[$k]['n'], round($summary[$k]['s'],2), $c[1]);
        coopRptExcel("quality_$since.xlsx", $title, array('항목','건수','금액','설명'), $rows, array(1,2));
    }
    coopRptHead("데이터 품질 점검");
?>
<form method="post" class="rpt-form">
<input type="hidden" name="show" value="<?=htmlspecialchars($show)?>">
<table class="table table-bordered table-condensed gridSixteen reserveTable formDetail"><tbody>
 <tr><td colspan="2" class="active text-center formHeader">기록일 이후</td><td colspan="14"><div class="row"><div class="col-sm-3"><input type="date" name="since" class="form-control" value="<?=$since?>"></div></div></td></tr>
 <tr><?=coopRptBtnRow()?></tr>
</tbody></table>
</form>
<h4 class="text-center"><?=$title?></h4>
<table class="table table-bordered table-condensed rpt-table">
 <thead><tr><th>항목</th><th>건수</th><th>금액</th><th>설명</th></tr></thead><tbody>
 <?php foreach ($checks as $k => $c) { ?>
  <tr <?=$k==$show?"style='background:#D4EFDF'":""?>><td><a href="?division=5&pdx=4&sub=60&since=<?=$since?>&show=<?=$k?>"><?=$c[0]?></a></td><td class="num <?=$summary[$k]['n']>0?'rpt-neg':''?>"><b><?=$summary[$k]['n']?></b></td><?=coopRptNumTd($summary[$k]['s'])?><td style="font-size:11px"><?=$c[1]?></td></tr>
 <?php } ?>
 </tbody></table>
<?php if (isset($checks[$show])) { ?>
<table class="table table-bordered table-condensed table-striped rpt-table" style="font-size:11px">
 <caption><b><?=$checks[$show][0]?></b> (<?=count($det)?>건<?=count($det)>=500?", 최대 500건":""?>)</caption>
 <thead><tr><th>업체</th><th>예약번호</th><th>금액</th><th>일시</th><th>메모</th></tr></thead><tbody>
 <?php foreach ($det as $r) { ?><tr><td><?=$r['rand_id']?></td><td><a href="base_reservation_m.php?estimateCode=<?=$r['reserveCode']?>&division=3&pdx=2&sub=15" target="_blank"><?=$r['reserveCode']?></a></td><?=coopRptNumTd($r['amt'])?><td><?=$r['d']?></td><td><?=htmlspecialchars($r['memo'])?></td></tr><?php } ?>
 </tbody></table>
<?php } ?>
<p class="text-muted" style="font-size:11px">이 화면은 조회만 합니다. 정리는 백업 후 별도 작업으로 진행하세요.</p>
<?php coopRptFoot(); ?>
<?php include "include/side_m.php" ?>
</body></html>
