<!doctype html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>데모에서는 쓸 수 없음</title>
    <style>
        body { font-family: system-ui, sans-serif; max-width: 32rem; margin: 20vh auto 0; padding: 0 1rem; line-height: 1.6; }
        a { display: inline-block; padding: .75rem 0; }
    </style>
</head>
<body>
<main>
    <h1><?= esc($message) ?></h1>
    <p>모바일 앱 연결, AI 생성·재분석, 계정·비밀번호·시스템 설정 변경은 꺼져 있습니다.</p>
    <a href="<?= esc(previous_url(), 'attr') ?>">이전 화면으로 돌아가기</a>
</main>
</body>
</html>
