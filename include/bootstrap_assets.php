<?php
/**
 * Bootstrap 버전 스위치 (header.php / header_n.php 에서 사용)
 *   5 = Bootstrap 5.3.8 + BS3 호환 레이어(css/bs3-compat.css, js/bs3-compat.js)
 *   3 = 기존 Bootstrap 3.3.1  ← 문제 생기면 PRT_BS_DEFAULT 를 3 으로 바꾸면 전체 즉시 롤백
 * 페이지 비교: URL 에 ?bs=3 (또는 &bs=3) 을 붙이면 그 요청만 BS3 로 렌더
 * 주의: /bootstrap5/css/bootstrap.min.css 는 표 셀 규칙 1개가 패치된 파일 (첫 줄 주석). 업그레이드 시 재적용.
 */
if (!defined('PRT_BS_DEFAULT')) {
    define('PRT_BS_DEFAULT', 5);
    define('PRT_BS', (isset($_GET['bs']) && $_GET['bs'] === '3') ? 3 : PRT_BS_DEFAULT);

    function prt_bs_ver($path)
    {
        $file = dirname(__DIR__) . $path;
        return is_file($file) ? filemtime($file) : '1';
    }

    // normalize.css 는 BS3 때와 같은 위치(bootstrap 직후)에 출력
    function prt_bs_css()
    {
        if (PRT_BS === 3) {
            return '<link rel="stylesheet" href="/bootstrap/css/bootstrap.min.css" />' . "\n"
                . '<link rel="stylesheet" href="/bootstrap/css/bootstrap-theme.min.css" />' . "\n"
                . '<link rel="stylesheet" href="/css/normalize.css" />' . "\n";
        }
        // bootstrap-theme.min.css(BS3 그라데이션·그림자)는 기존 화면과 같게 보이도록 BS5 모드에서도 유지
        return '<link rel="stylesheet" href="/bootstrap5/css/bootstrap.min.css?v=' . prt_bs_ver('/bootstrap5/css/bootstrap.min.css') . '" />' . "\n"
            . '<link rel="stylesheet" href="/css/bs3-compat.css?v=' . prt_bs_ver('/css/bs3-compat.css') . '" />' . "\n"
            . '<link rel="stylesheet" href="/bootstrap/css/bootstrap-theme.min.css" />' . "\n"
            . '<link rel="stylesheet" href="/css/normalize.css" />' . "\n";
    }

    function prt_bs_js()
    {
        if (PRT_BS === 3) {
            return '<script src="/bootstrap/js/bootstrap.min.js"></script>' . "\n";
        }
        return '<script src="/bootstrap5/js/bootstrap.bundle.min.js?v=5.3.8"></script>' . "\n"
            . '<script src="/js/bs3-compat.js?v=' . prt_bs_ver('/js/bs3-compat.js') . '"></script>' . "\n";
    }
}
