<?php
include "include/header.php";

if ($_COOKIE['MEMLOGIN_ADMIN_PURUN'] == "") {
    echo "<meta http-equiv='refresh' content='0; url=./login.php'>";
    exit;
}

require_once __DIR__ . '/include/reserve_change_log.php';

function rcv_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rcv_param($key, $default = '')
{
    return isset($_GET[$key]) ? trim((string)$_GET[$key]) : $default;
}

function rcv_date($date)
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : '';
}

function rcv_edit_url($code, $pricet)
{
    $sub = $pricet == '3' ? '25' : '15';
    $ty = $pricet == '3' ? '3' : '1';
    return 'base_reservation_m.php?estimateCode=' . urlencode($code) . '&division=3&pdx=2&sub=' . $sub . '&ty=' . $ty . '&pricet=' . urlencode($pricet);
}

$rcvTypes = array(
    'create'  => array('신규 접수', 'create'),
    'update'  => array('예약 수정', 'update'),
    'payment' => array('결제 등록', 'payment'),
    'refund'  => array('환불 신청', 'refund'),
);
$rcvKeyFields = array('rev_status' => 1, 'stDate' => 1, 'edDate' => 1, 'p_cnt' => 1, 'last_total' => 1);
$rcvMenu = 'division=' . urlencode(rcv_param('division', '3')) . '&pdx=' . urlencode(rcv_param('pdx', '2')) . '&sub=' . urlencode(rcv_param('sub'));

$today = date('Y-m-d');
$code = rcv_param('estimateCode');
$filter = array(
    'code'    => $code,
    'keyword' => rcv_param('keyword'),
    'user_id' => rcv_param('user_id'),
    'type'    => isset($rcvTypes[rcv_param('type')]) ? rcv_param('type') : '',
    // 예약 한 건을 볼 때는 기간 제한 없이 전체 이력
    'start'   => rcv_date(rcv_param('start_date', $code !== '' ? '' : date('Y-m-d', strtotime('-7 days')))),
    'end'     => rcv_date(rcv_param('end_date', $code !== '' ? '' : $today)),
);
$limit = 500;
$entries = rcl_read($filter, $limit);

// 상단 요약
$kpi = array('total' => count($entries), 'codes' => array(), 'create' => 0, 'cancel' => 0, 'money' => 0, 'payment' => 0);
$days = array();
foreach ($entries as $e) {
    $kpi['codes'][$e['code']] = true;
    if ($e['type'] === 'create') {
        $kpi['create']++;
    }
    if ($e['type'] === 'payment' || $e['type'] === 'refund') {
        $kpi['payment']++;
    }
    if ($e['type'] !== 'create') {
        foreach ($e['changes'] as $c) {
            if ($c['field'] === 'rev_status' && $c['after'] === '예약취소') {
                $kpi['cancel']++;
            }
            if ($c['field'] === 'last_total') {
                $kpi['money']++;
            }
        }
    }
    $days[substr($e['ts'], 0, 10)][] = $e;
}

// 예약 한 건 보기: 현재 예약 상태
$current = $code !== '' ? getReserveInfo(addslashes($code)) : null;

// 담당자 목록 (직원만)
$staff = array();
$rst = mysql_query("select userid, kor_name from member_list where division = 'admin' && (del_yn = 'N' or del_yn is null) order by kor_name", $dbConn);
while ($rst && ($row = mysql_fetch_assoc($rst))) {
    $staff[$row['userid']] = $row['kor_name'];
}

$weekNames = array('일', '월', '화', '수', '목', '금', '토');
?>

<style>
.rcl-wrap { color:#2f4050; }
.rcl-filter { background:#fff; border:1px solid #d9dee4; padding:12px 14px 2px; margin-bottom:14px; }
.rcl-filter .form-group { margin-bottom:10px; }
.rcl-filter label { font-size:12px; color:#687789; margin-bottom:3px; }

.rcl-rev { background:#fff; border:1px solid #d9dee4; border-top:3px solid #3a6ea5; padding:16px 18px; margin-bottom:14px; }
.rcl-rev-top { display:flex; flex-wrap:wrap; justify-content:space-between; gap:10px; align-items:flex-start; }
.rcl-rev h3 { margin:0 0 6px; font-size:18px; font-weight:bold; line-height:1.4; }
.rcl-rev-codes { color:#687789; font-size:12px; }
.rcl-rev-codes b { color:#2f4050; }
.rcl-rev-grid { display:flex; flex-wrap:wrap; gap:0; margin-top:14px; border-top:1px solid #eef1f4; }
.rcl-rev-grid > div { flex:1 1 150px; padding:10px 12px 0 0; }
.rcl-rev-grid span { display:block; font-size:11px; color:#8a97a5; }
.rcl-rev-grid strong { font-size:15px; }

.rcl-kpis { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:16px; }
.rcl-kpi { flex:1 1 140px; background:#fff; border:1px solid #d9dee4; padding:12px 14px; }
.rcl-kpi strong { display:block; font-size:24px; line-height:28px; }
.rcl-kpi span { color:#687789; font-size:12px; }
.rcl-kpi.cancel strong { color:#c9302c; }
.rcl-kpi.money strong { color:#b8740a; }

.rcl-day { margin-bottom:22px; }
.rcl-day-head { display:flex; align-items:center; gap:10px; margin:0 0 10px; }
.rcl-day-head h4 { margin:0; font-size:15px; font-weight:bold; }
.rcl-day-head small { color:#8a97a5; }
.rcl-day-head:after { content:""; flex:1; height:1px; background:#dfe4e9; }

.rcl-tl { position:relative; padding-left:26px; }
.rcl-tl:before { content:""; position:absolute; left:8px; top:4px; bottom:4px; width:2px; background:#e3e8ed; }
.rcl-item { position:relative; background:#fff; border:1px solid #d9dee4; margin-bottom:10px; }
.rcl-item:before { content:""; position:absolute; left:-23px; top:14px; width:12px; height:12px; border-radius:50%; background:#8a97a5; border:2px solid #fff; box-shadow:0 0 0 1px #c5ced6; }
.rcl-item.create:before { background:#3a6ea5; }
.rcl-item.update:before { background:#6b7a8a; }
.rcl-item.payment:before { background:#2e8b57; }
.rcl-item.refund:before, .rcl-item.cancel:before { background:#c9302c; }
.rcl-item.cancel { border-left:3px solid #c9302c; }

.rcl-item-head { display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:10px 14px; border-bottom:1px solid #eef1f4; }
.rcl-time { font-weight:bold; font-variant-numeric:tabular-nums; }
.rcl-type { display:inline-block; padding:2px 8px; font-size:12px; border-radius:2px; color:#fff; background:#6b7a8a; }
.rcl-type.create { background:#3a6ea5; }
.rcl-type.payment { background:#2e8b57; }
.rcl-type.refund, .rcl-type.cancel { background:#c9302c; }
.rcl-code { font-weight:bold; }
.rcl-booker { color:#2f4050; }
.rcl-product { color:#687789; max-width:420px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.rcl-user { margin-left:auto; color:#687789; font-size:12px; }

.rcl-keys { display:flex; flex-wrap:wrap; gap:8px; padding:10px 14px 0; }
.rcl-key { border:1px solid #f0d9a8; background:#fff8e8; padding:5px 10px; font-size:13px; }
.rcl-key b { margin-right:6px; color:#8a5a00; }
.rcl-key.cancel { border-color:#e8b9b8; background:#fdf1f1; }
.rcl-key.cancel b { color:#c9302c; }
.rcl-key del { color:#9aa5b1; }
.rcl-note { padding:10px 14px 0; font-weight:bold; color:#2e8b57; }
.rcl-note.refund { color:#c9302c; }

.rcl-changes { width:100%; margin:0; border-collapse:collapse; font-size:13px; table-layout:fixed; }
.rcl-changes th { font-weight:normal; color:#8a97a5; font-size:11px; padding:8px 14px 4px; text-align:left; }
.rcl-changes td { padding:6px 14px; border-top:1px solid #f1f3f6; vertical-align:top; }
.rcl-changes tr.key td.rcl-f { font-weight:bold; }
.rcl-g { width:90px; color:#8a97a5; font-size:12px; white-space:nowrap; }
.rcl-f { width:190px; }
.rcl-b, .rcl-a { white-space:pre-wrap; word-break:break-all; }
.rcl-b span, .rcl-a span { display:inline-block; padding:1px 6px; max-height:140px; overflow:auto; }
.rcl-b span { background:#fdf1f1; color:#a94442; text-decoration:line-through; text-decoration-color:rgba(169,68,66,.45); }
.rcl-a span { background:#edf7ef; color:#1f6b3a; }
.rcl-arrow { width:20px; color:#b5bfc9; text-align:center; }
.rcl-b .rcl-empty-val, .rcl-a .rcl-empty-val { color:#b5bfc9; font-style:italic; text-decoration:none !important; background:none !important; }
.rcl-more { padding:8px 14px 10px; }
.rcl-more summary { cursor:pointer; color:#337ab7; font-size:12px; }
.rcl-nochange { padding:10px 14px; color:#8a97a5; font-size:12px; }
.rcl-none { background:#fff; border:1px dashed #cfd6dd; padding:40px; text-align:center; color:#8a97a5; }

@media (max-width: 767px) {
    .rcl-g, .rcl-arrow { display:none; }
    .rcl-changes th { display:none; }
    .rcl-changes td { display:block; border-top:0; padding:2px 14px; }
    .rcl-changes tr { display:block; border-top:1px solid #f1f3f6; padding:4px 0; }
    .rcl-user { margin-left:0; width:100%; }
}
</style>

<div id="contentwrapper">
    <div class="main_content rcl-wrap">
        <div id="jCrumbs" class="breadCrumb module">
            <ul>
                <li><a href="/"><i class="glyphicon glyphicon-home"></i></a></li>
                <li>예약관리</li>
                <li>예약 변경 이력</li>
            </ul>
        </div>

        <?php if ($code !== ''): ?>
            <?php
            $curPricet = $current ? $current['pricet'] : (isset($entries[0]['pricet']) ? $entries[0]['pricet'] : '');
            ?>
            <div class="rcl-rev">
                <div class="rcl-rev-top">
                    <div>
                        <h3><?=rcv_h($current ? trim(html_entity_decode(strip_tags($current['p_name']), ENT_QUOTES, 'UTF-8')) : '예약 정보를 찾을 수 없습니다')?></h3>
                        <div class="rcl-rev-codes">
                            예약번호 <b><?=rcv_h($code)?></b>
                            <?php if ($current && $current['grand_revNo'] !== ''): ?> · 통합예약번호 <b><?=rcv_h($current['grand_revNo'])?></b><?php endif; ?>
                            <?php if ($current): ?> · 접수일 <?=rcv_h($current['revDate'])?><?php endif; ?>
                        </div>
                    </div>
                    <div>
                        <?php if ($current): ?>
                            <a href="<?=rcv_h(rcv_edit_url($code, $curPricet))?>" class="btn btn-primary btn-sm">예약 화면으로</a>
                        <?php endif; ?>
                        <a href="reserve_change_log.php?<?=$rcvMenu?>" class="btn btn-default btn-sm">전체 변경 이력</a>
                    </div>
                </div>
                <?php if ($current): ?>
                    <div class="rcl-rev-grid">
                        <div><span>예약상태</span><strong><?=rcv_h(rcl_label($current['rev_status'], 'rev'))?></strong></div>
                        <div><span>결제상태</span><strong><?=rcv_h(rcl_label($current['payment_st'], 'pay'))?></strong></div>
                        <div><span>예약자</span><strong><?=rcv_h($current['book_pri'])?></strong></div>
                        <div><span>여행기간</span><strong><?=rcv_h($current['stDate'])?> ~ <?=rcv_h(rcl_norm($current['edDate'], 'date'))?></strong></div>
                        <div><span>인원</span><strong><?=rcv_h((int)$current['p_cnt'])?>명</strong></div>
                        <div><span>총금액 / 발란스</span><strong><?=rcv_h(rcl_label(rcl_norm($current['last_total'], 'money'), 'money'))?> / <?=rcv_h(rcl_label(rcl_norm($current['last_bal'], 'money'), 'money'))?></strong></div>
                        <div><span>변경 기록</span><strong><?=rcv_h(count($entries))?>건</strong></div>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <form action="reserve_change_log.php" method="get" class="rcl-filter">
                <input type="hidden" name="division" value="<?=rcv_h(rcv_param('division', '3'))?>">
                <input type="hidden" name="pdx" value="<?=rcv_h(rcv_param('pdx', '2'))?>">
                <input type="hidden" name="sub" value="<?=rcv_h(rcv_param('sub'))?>">
                <div class="row">
                    <div class="col-sm-2">
                        <div class="form-group">
                            <label>시작일</label>
                            <input type="date" name="start_date" value="<?=rcv_h($filter['start'])?>" max="<?=rcv_h($today)?>" class="form-control input-sm">
                        </div>
                    </div>
                    <div class="col-sm-2">
                        <div class="form-group">
                            <label>종료일</label>
                            <input type="date" name="end_date" value="<?=rcv_h($filter['end'])?>" max="<?=rcv_h($today)?>" class="form-control input-sm">
                        </div>
                    </div>
                    <div class="col-sm-3">
                        <div class="form-group">
                            <label>예약번호 / 예약자 / 상품명</label>
                            <input type="text" name="keyword" value="<?=rcv_h($filter['keyword'])?>" class="form-control input-sm" placeholder="예: PUR1234, 홍길동">
                        </div>
                    </div>
                    <div class="col-sm-2">
                        <div class="form-group">
                            <label>담당자</label>
                            <select name="user_id" class="form-control input-sm">
                                <option value="">전체</option>
                                <?php foreach ($staff as $uid => $name): ?>
                                    <option value="<?=rcv_h($uid)?>"<?=$filter['user_id'] === (string)$uid ? ' selected' : ''?>><?=rcv_h($name . ' (' . $uid . ')')?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-2">
                        <div class="form-group">
                            <label>구분</label>
                            <select name="type" class="form-control input-sm">
                                <option value="">전체</option>
                                <?php foreach ($rcvTypes as $t => $meta): ?>
                                    <option value="<?=$t?>"<?=$filter['type'] === $t ? ' selected' : ''?>><?=$meta[0]?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-1">
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary btn-sm btn-block">조회</button>
                        </div>
                    </div>
                </div>
            </form>

            <div class="rcl-kpis">
                <div class="rcl-kpi"><strong><?=rcv_h($kpi['total'])?></strong><span>변경 기록<?=$kpi['total'] >= $limit ? ' (최근 ' . $limit . '건)' : ''?></span></div>
                <div class="rcl-kpi"><strong><?=rcv_h(count($kpi['codes']))?></strong><span>변경된 예약</span></div>
                <div class="rcl-kpi"><strong><?=rcv_h($kpi['create'])?></strong><span>신규 접수</span></div>
                <div class="rcl-kpi cancel"><strong><?=rcv_h($kpi['cancel'])?></strong><span>예약 취소</span></div>
                <div class="rcl-kpi money"><strong><?=rcv_h($kpi['money'])?></strong><span>총금액 변경</span></div>
                <div class="rcl-kpi"><strong><?=rcv_h($kpi['payment'])?></strong><span>결제 · 환불</span></div>
            </div>
        <?php endif; ?>

        <?php if (empty($entries)): ?>
            <div class="rcl-none">
                <?=$code !== '' ? '이 예약의 변경 기록이 없습니다.<br><small>변경 이력은 이 기능 적용 이후 저장분부터 쌓입니다.</small>' : '조회 기간에 예약 변경 기록이 없습니다.'?>
            </div>
        <?php endif; ?>

        <?php foreach ($days as $day => $dayEntries): ?>
            <div class="rcl-day">
                <div class="rcl-day-head">
                    <h4><?=rcv_h($day)?> (<?=$weekNames[(int)date('w', strtotime($day))]?>)</h4>
                    <small><?=count($dayEntries)?>건</small>
                </div>
                <div class="rcl-tl">
                    <?php foreach ($dayEntries as $e): ?>
                        <?php
                        $type = isset($rcvTypes[$e['type']]) ? $e['type'] : 'update';
                        $typeLabel = $rcvTypes[$type][0];
                        $keys = array();
                        $isCancel = false;
                        if ($type !== 'create') {
                            foreach ($e['changes'] as $c) {
                                if (isset($rcvKeyFields[$c['field']])) {
                                    $keys[] = $c;
                                }
                                if ($c['field'] === 'rev_status' && $c['after'] === '예약취소') {
                                    $isCancel = true;
                                }
                            }
                        }
                        if ($isCancel) {
                            $typeLabel = '예약 취소';
                        }
                        $cls = $isCancel ? 'cancel' : $type;
                        ?>
                        <div class="rcl-item <?=$cls?>">
                            <div class="rcl-item-head">
                                <span class="rcl-time"><?=rcv_h(date('H:i', strtotime($e['ts'])))?></span>
                                <span class="rcl-type <?=$cls?>"><?=rcv_h($typeLabel)?></span>
                                <?php if ($code === ''): ?>
                                    <a class="rcl-code" href="reserve_change_log.php?estimateCode=<?=rcv_h(urlencode($e['code']))?>&<?=$rcvMenu?>" title="이 예약의 전체 이력"><?=rcv_h($e['code'])?></a>
                                    <span class="rcl-booker"><?=rcv_h($e['booker'])?></span>
                                    <span class="rcl-product" title="<?=rcv_h($e['product'])?>"><?=rcv_h($e['product'])?></span>
                                <?php endif; ?>
                                <span class="rcl-user">담당 <?=rcv_h($e['user_name'] !== '' ? $e['user_name'] . ' (' . $e['user_id'] . ')' : $e['user_id'])?></span>
                            </div>

                            <?php if ($e['note'] !== ''): ?>
                                <div class="rcl-note <?=$type?>"><?=rcv_h($e['note'])?></div>
                            <?php endif; ?>

                            <?php if ($keys): ?>
                                <div class="rcl-keys">
                                    <?php foreach ($keys as $c): ?>
                                        <div class="rcl-key<?=$c['field'] === 'rev_status' && $isCancel ? ' cancel' : ''?>">
                                            <b><?=rcv_h($c['label'])?></b>
                                            <del><?=rcv_h($c['before'] !== '' ? $c['before'] : '없음')?></del>
                                            &rarr; <strong><?=rcv_h($c['after'] !== '' ? $c['after'] : '없음')?></strong>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($e['changes'])): ?>
                                <div class="rcl-nochange"><?=$type === 'create' ? '등록 정보 없음' : '예약 정보 변경 없음'?></div>
                            <?php else: ?>
                                <?php ob_start(); ?>
                                <table class="rcl-changes">
                                    <tr><th class="rcl-g">구분</th><th class="rcl-f">항목</th><th><?=$type === 'create' ? '' : '변경 전'?></th><th class="rcl-arrow"></th><th><?=$type === 'create' ? '등록 내용' : '변경 후'?></th></tr>
                                    <?php foreach ($e['changes'] as $c): ?>
                                        <tr<?=isset($rcvKeyFields[$c['field']]) ? ' class="key"' : ''?>>
                                            <td class="rcl-g"><?=rcv_h($c['group'])?></td>
                                            <td class="rcl-f"><?=rcv_h($c['label'])?></td>
                                            <?php if ($type === 'create'): ?>
                                                <td class="rcl-b"></td><td class="rcl-arrow"></td>
                                            <?php else: ?>
                                                <td class="rcl-b"><?=$c['before'] !== '' ? '<span>' . rcv_h($c['before']) . '</span>' : '<span class="rcl-empty-val">(없음)</span>'?></td>
                                                <td class="rcl-arrow">&rarr;</td>
                                            <?php endif; ?>
                                            <td class="rcl-a"><?=$c['after'] !== '' ? '<span>' . rcv_h($c['after']) . '</span>' : '<span class="rcl-empty-val">(삭제됨)</span>'?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                                <?php $table = ob_get_clean(); ?>
                                <?php if ($type === 'create'): ?>
                                    <details class="rcl-more">
                                        <summary>등록 내용 보기 (<?=count($e['changes'])?>개 항목)</summary>
                                        <?=$table?>
                                    </details>
                                <?php else: ?>
                                    <div style="padding-bottom:4px"><?=$table?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include "include/side_m.php"; ?>
