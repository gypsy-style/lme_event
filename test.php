<?php
require_once('vendor/autoload.php'); //LINE BOT SDKを読み込み
require_once('../../../wp-load.php'); //WordPressの基本機能を読み込み
require_once('line-members.php'); //LINE Connectを読み込み
require_once('includes/html.php');

$enabled_coupon = get_option('enabled_coupon');
$not_exist_redirect = get_option('not_exist_redirect');
$not_exist_alert_message = get_option('not_exist_alert_message');
$show_banner = get_option('show_banner');
$front_css   = LMF_PLUGIN_DIR . 'css/front.css';
$default_css   = LMF_PLUGIN_DIR . 'css/default.css';
$front_init_mosaka_css   = LMF_PLUGIN_DIR . 'css/front-init-mosaka.css';
?>
<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">

    <meta name="robots" content="noindex,follow">
    <meta name="viewport" content="width=device-width,user-scalable=no">
    <meta name="format-detection" content="telephone=no" />

    <link href="./css/default.css?ver=<?= file_exists($default_css) ? filemtime($default_css) : '1.0.0' ?>" rel="stylesheet" media="all">
    <link href="./css/front.css?ver=<?= file_exists($front_css) ? filemtime($front_css) : '1.0.0' ?>" rel="stylesheet" media="all">
    <link href="./css/front-init-mosaka.css?ver=<?= file_exists($front_init_mosaka_css) ? filemtime($front_init_mosaka_css) : '1.0.0' ?>" rel="stylesheet" media="all">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" type="text/javascript"></script>
    

    <title>テスト</title>

</head>

<body class="lmf-point_body cust">
    <div class="lmf-container">
        <div class="lmf-title_block">
            <h1 class="title">テスト</h1>
        </div>

        <main class="lmf-main_contents">
            <section class="lmf-content">
                <div class="lmf-user_block">

                </div>
                <div id="contents-area">
                    <h2>This is test</h2>
                </div>

            </section>
        </main>
    </div><!-- /.lmf-container -->
</body>

</html>