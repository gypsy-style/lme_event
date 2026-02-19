<?php

/**
 * Created by PhpStorm.
 * User: sawadakeisuke
 * Date: 5/16/22
 * Time: 10:32 AM
 */

declare(strict_types=1);
require_once('message.php');
require_once('richmenu.php');
require_once(plugin_dir_path(plugin_dir_path(__FILE__)) . 'extensions/custom_fields.php');

use \chillerlan\QRCode\QRCode;
use \chillerlan\QRCode\QROptions;
// use chillerlan\Settings\SettingsContainerInterface;
require_once(plugin_dir_path(plugin_dir_path(__FILE__)) . 'vendor/autoload.php');

class endpoints
{
    static $endpoint_functions = [
        'register_line_user',
        'entry_request',
        'entried_event',
        'cancel_event',
        'event_entry_list',
        'event_entry_list_history',
        'event_list',
        'event_archive',
        'is_event_checkin',
        'get_user_id',
        'is_user_entried',
        'get_mypage',
        'get_profile',
        'update_line_user',

        'line_api_error',
        'point_history',
        'event_checkin',
        'get_latest_point_info',
        'now_point',
        'point_card',
        'point_use',
    ];

    /**
     * event_checkin の投稿タイトルを生成（完全一致前提）
     * 例: "User 635 Event ID 4051"
     * @param mixed $user_id
     * @param mixed $event_id
     * @return string
     */
    private static function build_event_checkin_title($user_id, $event_id)
    {
        $user_id = (int)$user_id;
        $event_id = (int)$event_id;
        return "User {$user_id} Event ID {$event_id}";
    }

    /**
     * event_checkin をタイトル完全一致で探す（再検索しない）
     * @param mixed $user_id
     * @param mixed $event_id
     * @return int 投稿ID。見つからなければ 0
     */
    private static function find_event_checkin_post_id_by_title($user_id, $event_id)
{
    $title = self::build_event_checkin_title($user_id, $event_id);
    $query = new WP_Query([
        'post_type'      => 'event_checkin',
        'title'          => $title,
        'post_status'    => 'all',
        'posts_per_page' => 1,
        'no_found_rows'  => true,
        'ignore_sticky_posts' => true,
        'update_post_term_cache' => false,
        'update_post_meta_cache' => false,
        'orderby'        => 'post_date ID',
        'order'          => 'ASC',
    ]);
    $post = !empty($query->post) ? $query->post : null;
    return ($post && isset($post->ID)) ? (int)$post->ID : 0;
}
    /**
     * QRコードからのアクセス
     * 電話番号で個人判別
     * @return void 
     */
    static function search_line_user()
    {
        $phone = $_POST['phone'];
        // ポイントアップいくらするか
        $up_point = isset($_POST['up_point']) && !empty($_POST['up_point']) ? $_POST['up_point'] : 1;
        $line_user_data = get_posts([
            'numberposts' => 1,
            'post_type' => 'line_user',
            'meta_key' => 'phone',
            'meta_value' => $phone
        ]);
    }

    /**
     * 本登録時の処理・更新
     * @return bool 
     */
    static function register_line_user()
    {
        //     $access_token = get_option('channnel_access_token');
        //     $channelSecret = get_option('channnel_access_token_secret');
        $post_type = 'line_user';

        // $type = $_REQUEST['type'];
        $accessToken = $_REQUEST['access_token'];
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        // echo json_encode(['userId' => $lineProfile['userId'], 'displayName' => $lineProfile['displayName']]);
        // exit;
        $line_id = $lineProfile['userId'];
        $replacedDisplayName = replace_emoji($lineProfile['displayName'], '*');





        // 存在チェック
        // $query = new WP_Query(array(
        //     'post_type' => 'line_user', // 投稿タイプを指定 (必要に応じてカスタム投稿タイプに変更)
        //     'meta_key' => 'line_id', // カスタムフィールドのキーを指定
        //     'meta_value' => $line_id, // カスタムフィールドの値を指定
        //     'posts_per_page' => 1, // 1件だけ取得（該当する投稿があれば）
        // ));
        // if ($query->have_posts()) {
        //     while ($query->have_posts()) {
        //         $query->the_post();
        //         $post_id = get_the_ID();
        //         if ($richmenu2) {
        //             update_post_meta($post_id, 'richmenu_id', $richmenu2);
        //             lineconnectRichmenu::updateRichMenu($line_id, $richmenu2);
        //         }
        //     }

        //     return true;
        // }
        wp_reset_postdata();

        $my_post = array(
            'post_title' => $replacedDisplayName,
            'post_type' => $post_type,
            'post_content' => '',
            'post_status' => 'publish', //公開ステータス
            'post_author' => 1, //ユーザーID
            'post_name' => $line_id, //投稿スラッグ（パーマリンク）
            'post_excerpt' => '概要',
            'post_category' => array(), //カテゴリを配列で
            'tags_input' => array() //タグを配列で
        );

        $post_id = wp_insert_post($my_post, true);

        if (is_array($_REQUEST)) {
            foreach ($_REQUEST as $key_name => $key_value) {
                update_post_meta($post_id, $key_name, $key_value);
            }
        }
        // line_idも更新
        update_post_meta($post_id, 'line_id', $line_id);
        // 本登録時はリッチメニューも更新
        $richmenu2 = get_option('richmenu_2');
        lineconnectRichmenu::updateRichMenu($line_id, $richmenu2);

        if ($richmenu2) {
            update_post_meta($post_id, 'richmenu_id', $richmenu2);
        }

        // ゲストとして登録
        update_post_meta($post_id, 'member_rank', 'ゲスト');

        // リッチメニュー更新
        // if ($type != 'edit') {
        //     if ($richmenu2) {
        //         lineconnectRichmenu::updateRichMenu($line_id, $richmenu2);
        //     }

        // $form_thanks_text = get_option('form_thanks_text');
        // $message = lineconnectMessage::createTextMessage($form_thanks_text);

        // if ($message != null) {
        //     //Bot作成
        //     $httpClient = new \LINE\LINEBot\HTTPClient\CurlHTTPClient($access_token);
        //     $bot = new \LINE\LINEBot($httpClient, ['channelSecret' => $channelSecret]);

        //     //応答メッセージ送信
        //     $resp = $bot->pushMessage($line_id, $message);
        // }
        // }
        return true;
    }


    static function entried_event($request)
    {
        $event_id = $request->get_param('event_id');
        $accessToken = $request->get_param('access_token');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        // イベント情報取得
        $event_post = get_post($event_id);
        if (!$event_post) {
            echo json_encode(['status' => 'error', 'message' => 'event data not found']);
            exit;
        }

        if ($line_user_query->have_posts()) {
            // 3. line_user が存在すれば postID を取得
            $line_user_post_id = $line_user_query->posts[0]->ID;
            // 
            // タイトル
            $event_title = get_the_title($event_id);

            // アイキャッチ画像
            $thumbnail_url = get_the_post_thumbnail_url($event_id, 'full');

            // カテゴリー
            $categories = get_the_terms($event_id, 'event_category'); // カスタムタクソノミー名に置き換える
            $category_names = [];
            if (!empty($categories) && !is_wp_error($categories)) {
                foreach ($categories as $category) {
                    $category_names[] = $category->name;
                }
            }

            // タグ
            $tags = get_the_terms($event_id, 'post_tag'); // デフォルトのタグタクソノミー
            $tag_names = [];
            if (!empty($tags) && !is_wp_error($tags)) {
                foreach ($tags as $tag) {
                    $tag_names[] = $tag->name;
                }
            }
            // カスタムフィールド
            $event_date = get_post_meta($event_id, 'event_date', true);
            $today = new DateTime(); // 今日の日付
            $event_date_object = new DateTime($event_date);
            // 5日前の計算
            $five_days_before = clone $event_date_object;
            $five_days_before->modify('-5 days');
            $show_cancel_button = ($today <= $five_days_before);

            $event_date_override = get_post_meta($event_id, 'event_date_override', true);
            $weekdays = get_weekdays();

            $liff_id_event_schedule = get_option('liff_id_event_schedule');
            $event_schedule_link = 'https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id;

            if (!empty($event_date)) {
                $date = new DateTime($event_date);
                // 整形した日付を生成
                $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                if (!empty($event_date_override)) {
                    $formatted_date = $event_date_override;
                }
            }

            $tags = get_the_terms($event_id, 'event_tag');
            // タグが存在する場合に処理を実行
            $formatted_tag_icon = '';
            if ($tags && !is_wp_error($tags)) {
                // echo '<div class="event-tags">';
                foreach ($tags as $tag) {
                    $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                    if (!$icon_class_name) {
                        $icon_class_name = 'icon_or';
                    }
                    // タグ名を <span> で囲む
                    $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                }
            }

            // 申し込み情報詳細を取得
            // wp_reset_postdata();
            $args = array(
                'post_type' => 'entry_history',
                'meta_query' => [
                    [
                        'key' => 'user_id',
                        'value' => $line_user_post_id,
                        'compare' => '='
                    ],
                    [
                        'key' => 'event_id',
                        'value' => $event_id,
                        'compare' => '='
                    ]
                ]
            );

            $entry_history = get_posts($args);

            $response = print_r($entry_history, true);

            if (isset($entry_history) && !empty($entry_history)) {
                $entry_history_id = $entry_history[0]->ID;
                $entry_history_comment = get_post_meta($entry_history_id, 'comment', true);
                // 申込内容（設問ごとに別metaで保存）
                $selected = [];
                $v1 = get_post_meta($entry_history_id, 'event_types', true);
                $v2 = get_post_meta($entry_history_id, 'event_type2_answers', true);
                $v3 = get_post_meta($entry_history_id, 'event_type3_answers', true);
                $v4 = get_post_meta($entry_history_id, 'event_type4_answers', true);
                foreach ([$v1, $v2, $v3, $v4] as $v) {
                    $v = is_string($v) ? trim($v) : '';
                    if ($v !== '') $selected[] = $v;
                }
                $event_types = '';
                foreach ($selected as $event_type) {
                    $event_types .= '<li>' . esc_html($event_type) . '</li>' . PHP_EOL;
                }
            }

            $html = '';
            $html .= '<div class="lmf-status_box"><span class="icon already">申込済み済</span></div>' . PHP_EOL;
            $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>' . PHP_EOL;
            $html .= '<p class="data_box">' . $formatted_date . '</p>' . PHP_EOL;
            $html .= '<h2>' . $event_title . '</h2>' . PHP_EOL;
            $html .= '<p class="lmf-link_box right"><a href="' . $event_schedule_link . '">イベント詳細はこちら</a></p>' . PHP_EOL;
            $html .= '<hr>' . PHP_EOL;
            $html .= '<form action="#">' . PHP_EOL;
            $html .= '    <dl class="lmf-form_box cancel">' . PHP_EOL;
            $html .= '        <dt>申し込み状況</dt>' . PHP_EOL;
            $html .= '        <dd class="left">' . PHP_EOL;
            $html .= '            <ul class="lmf-check_list">' . PHP_EOL . $event_types . '</ul>';
            $html .= '        </dd>' . PHP_EOL;
            $html .= '        <dt>メッセージ</dt>' . PHP_EOL;
            $html .= '        <dd class="text">' . $entry_history_comment . '</dd>' . PHP_EOL;
            $html .= '    </dl>' . PHP_EOL;
            $html .= '    <p class="center bold color__2nd">開催日5日前まで変更・キャンセルが可能です</p>' . PHP_EOL;
            if ($show_cancel_button) {
                $html .= '    <p class="lmf-btn_box" id="btn-cancel"><button data-event_id="' . $event_id . '" data-user_id="' . $line_user_post_id . '" type="button">申し込みをキャンセルする</button></p>' . PHP_EOL;
            }
            $html .= '</form>' . PHP_EOL;
            $html .= '</div>' . PHP_EOL;
            header("Content-type: application/json; charset=UTF-8");
            echo json_encode(['html' => $html, 'response' => $response]);
        } else {
            // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk

        }
    }

    static function cancel_event($request)
    {
        $user_id = $request->get_param('user_id');
        $event_id = $request->get_param('event_id');

        if (!$user_id || !$event_id) {
            echo json_encode(['status' => 'error', 'message' => 'Missing user_id or event_id']);
            exit;
        }

        // 該当する `entry_history` の投稿を取得
        $args = [
            'post_type'      => 'entry_history',
            'posts_per_page' => -1,
            'meta_query'     => [
                'relation' => 'AND',
                [
                    'key'     => 'user_id',
                    'value'   => $user_id,
                    'compare' => '='
                ],
                [
                    'key'     => 'event_id',
                    'value'   => $event_id,
                    'compare' => '='
                ],
            ],
        ];

        $query = new WP_Query($args);

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $post_id = get_the_ID();

                // 投稿を削除
                wp_delete_post($post_id, true);
            }
            wp_reset_postdata();

            echo json_encode(['status' => 'success', 'message' => 'Entry canceled successfully']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No matching entry found']);
        }
        exit;
    }

    /**
     * 申し込み用の一覧ページ
     * すでに申し込んだイベントは省く
     * @return void 
     */
    static function event_entry_list()
    {
        $weekdays = get_weekdays();
        $html = '';
        $liff_id_event_entry = get_option('liff_id_event_entry');
        $accessToken = $_REQUEST['access_token'];
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }

        $line_id = $lineProfile['userId'];

        // line_user から user_id(postId) を取得
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if (!$line_user_query->have_posts()) {
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $line_user_query->the_post();
        $user_id = get_the_ID();
        $member_rank = get_post_meta($user_id, 'member_rank', true);
        wp_reset_postdata();

        // entry_history から申し込まれたイベント ID を取得
        $entry_history_query = new WP_Query([
            'post_type' => 'entry_history',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'user_id',
                    'value' => $user_id,
                    'compare' => '='
                ]
            ]
        ]);

        $applied_event_ids = [];
        while ($entry_history_query->have_posts()) {
            $entry_history_query->the_post();
            $applied_event_ids[] = get_post_meta(get_the_ID(), 'event_id', true);
        }
        wp_reset_postdata();

        // カテゴリーを取得
        $categories = get_categories(array(
            'taxonomy' => 'event_category', // カテゴリータクソノミー
            'hide_empty' => false,    // 投稿がないカテゴリーも表示
        ));

        // html生成
        $html .= '<input type="radio" name="rank_tab" id="tab_check01" class="vibtn" checked>';
        foreach ($categories as $index => $category) {
            $html .= '<input type="radio" name="rank_tab" id="tab_' . esc_attr($category->slug) . '" class="vibtn">';
        }
        $html .= '<ul class="lmf-tab_list">';
        $html .= '<li><label for="tab_check01">すべて</label></li>';
        foreach ($categories as $category) {
            $html .= '<li><label for="tab_' . esc_attr($category->slug) . '">' . esc_attr($category->name) . '</label></li>';
        }
        $html .= '</ul>';



        $html .= '<div class="lmf-tab_area">';
        $html .= '<section class="section">';
        $html .= '<ul class="lmf-card_list">';
        // カテゴリーすべてを取得
        $event_query_args = [
            'post_type'      => 'event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'meta_key'       => 'event_date', // ソート基準となるカスタムフィールド
            'orderby'        => 'meta_value', // meta_valueでソート
            'order'          => 'ASC',        // 昇順
            'meta_type'      => 'DATE',       // meta_valueのデータ型を指定 (日付の場合)
            'meta_query'     => [
                [
                    'key'     => 'event_date', // カスタムフィールドのキー
                    'value'   => date('Y-m-d'), // 今日の日付
                    'compare' => '>=',          // 今日以降の日付
                    'type'    => 'DATE',        // データ型を指定
                ],
                [
                    'key'     => 'event_types',
                    'value'   => '', // 空の値を指定
                    'compare' => '!=', // 空でないものを取得
                ],
            ],
        ];

        // ゲスト: check02 OR event_all_users=1（カテゴリ無関係）
        if ($member_rank === 'ゲスト') {
            $ids_check02 = [];
            $q1 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $event_query_args['meta_query'],
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]],
            ]);
            if ($q1->have_posts()) { $ids_check02 = $q1->posts; }

            $ids_all_users = [];
            $meta_all = $event_query_args['meta_query'];
            $meta_all[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q2 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all,
            ]);
            if ($q2->have_posts()) { $ids_all_users = $q2->posts; }

            $ids = array_values(array_unique(array_merge($ids_check02, $ids_all_users)));
            if (!empty($ids)) {
                if (isset($event_query_args['tax_query'])) unset($event_query_args['tax_query']);
                $event_query_args['post__in'] = $ids;
            } else {
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]];
            }
        }

        if (!empty($applied_event_ids)) {
            $event_query_args['post__not_in'] = $applied_event_ids; // 申し込まれていないイベントを取得
        }

        $event_query = new WP_Query($event_query_args);
        $previous_month = null;
        $current_month = null;

        while ($event_query->have_posts()) {
            $event_query->the_post();
            $event_id = get_the_ID();
            $event_title = get_the_title();

            $event_date = get_post_meta($event_id, 'event_date', true);
            $event_date_override = get_post_meta($event_id, 'event_date_override', true);
            $formatted_date = '';
            if ($event_date_override) {
                $formatted_date = $event_date_override;
            } else {
                if (!empty($event_date)) {
                    $date = new DateTime($event_date);
                    // 整形した日付を生成
                    $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                    $current_month = $date->format('Y年n月');
                }
            }

            // 月が変わったらラベルを挿入
            if ($previous_month !== $current_month) {
                $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                $previous_month = $current_month;
            }


            $html .= '<li><a href="https://liff.line.me/' . $liff_id_event_entry . '?event_id=' . $event_id . '">';
            $html .= '<p class="data_box">' . $formatted_date . '</p>';
            $html .= '<h3 class="name">' . $event_title . '</h3>';
            // タグ
            $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
            $formatted_tag_icon = '';
            if ($tags && !is_wp_error($tags)) {
                foreach ($tags as $tag) {
                    $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                    if (!$icon_class_name) {
                        $icon_class_name = 'icon_or';
                    }
                    // タグ名を <span> で囲む
                    $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                }
            }
            $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
            $html .= '</a>';
            $html .= '</li>';
        }
        $html .= '</ul>';
        $html .= '</section>';
        wp_reset_postdata();

        // カテゴリーごと
        foreach ($categories as $category) {
            $event_query_args['tax_query'] = [
                [
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => $category->slug,
                ],
            ];
            $event_query = new WP_Query($event_query_args);
            $previous_month = null;
            $current_month = null;
            $html .= '<section class="section">';
            $html .= '<ul class="lmf-card_list">';
            if ($member_rank != 'ゲスト' || ($member_rank == 'ゲスト' && $category->slug == 'check02')) {
                while ($event_query->have_posts()) {
                    $event_query->the_post();
                    $event_id = get_the_ID();
                    $event_title = get_the_title();


                    $event_date = get_post_meta($event_id, 'event_date', true);
                    $event_date_override = get_post_meta($event_id, 'event_date_override', true);
                    $formatted_date = '';
                    if ($event_date_override) {
                        $formatted_date = $event_date_override;
                    } else {
                        if (!empty($event_date)) {
                            $date = new DateTime($event_date);
                            // 整形した日付を生成
                            $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                            $current_month = $date->format('Y年n月');
                        }
                    }
                    // 月が変わったらラベルを挿入
                    if ($previous_month !== $current_month) {
                        $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                        $previous_month = $current_month;
                    }


                    $html .= '<li><a href="https://liff.line.me/' . $liff_id_event_entry . '?event_id=' . $event_id . '">';
                    $html .= '<p class="data_box">' . $formatted_date . '</p>';
                    $html .= '<h3 class="name">' . $event_title . '</h3>';
                    // タグ
                    $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
                    $formatted_tag_icon = '';
                    if ($tags && !is_wp_error($tags)) {
                        foreach ($tags as $tag) {
                            $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                            if (!$icon_class_name) {
                                $icon_class_name = 'icon_or';
                            }
                            // タグ名を <span> で囲む
                            $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                        }
                    }
                    $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
                    $html .= '</a>';
                    $html .= '</li>';
                }
            }
            $html .= '</ul>';
            $html .= '</section>';
            wp_reset_postdata();
        }


        $html .= '</div>';
        $return['html'] = $html;

        header("Content-type: application/json; charset=UTF-8");
        echo json_encode($return);
    }

    /**
     * 申し込み済み一覧
     * 日時が過ぎたら表示させない
     * @return void 
     */
    static function event_entry_list_history()
    {
        $weekdays = get_weekdays();
        $html = '';
        $liff_id_entried_event = get_option('liff_id_entried_event');
        $accessToken = $_REQUEST['access_token'];
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }

        $line_id = $lineProfile['userId'];

        // line_user から user_id(postId) を取得
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if (!$line_user_query->have_posts()) {
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $line_user_query->the_post();
        $user_id = get_the_ID();
        $member_rank = get_post_meta($user_id, 'member_rank', true);
        wp_reset_postdata();

        // entry_history から申し込まれたイベント ID を取得
        $entry_history_query = new WP_Query([
            'post_type' => 'entry_history',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'user_id',
                    'value' => $user_id,
                    'compare' => '='
                ]
            ]
        ]);

        $applied_event_ids = [];
        while ($entry_history_query->have_posts()) {
            $entry_history_query->the_post();
            $applied_event_ids[] = get_post_meta(get_the_ID(), 'event_id', true);
        }
        wp_reset_postdata();

        // カテゴリーを取得
        $categories = get_categories(array(
            'taxonomy' => 'event_category', // カテゴリータクソノミー
            'hide_empty' => false,    // 投稿がないカテゴリーも表示
        ));

        // html生成
        $html .= '<input type="radio" name="rank_tab" id="tab_check01" class="vibtn" checked>';
        foreach ($categories as $index => $category) {
            $html .= '<input type="radio" name="rank_tab" id="tab_' . esc_attr($category->slug) . '" class="vibtn">';
        }
        $html .= '<ul class="lmf-tab_list">';
        $html .= '<li><label for="tab_check01">すべて</label></li>';
        foreach ($categories as $category) {
            $html .= '<li><label for="tab_' . esc_attr($category->slug) . '">' . esc_attr($category->name) . '</label></li>';
        }
        $html .= '</ul>';



        $html .= '<div class="lmf-tab_area">';
        $html .= '<section class="section">';
        $html .= '<ul class="lmf-card_list">';
        // カテゴリーすべてを取得
        $event_query_args = [
            'post_type'      => 'event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'meta_key'       => 'event_date', // ソート基準となるカスタムフィールド
            'orderby'        => 'meta_value', // meta_valueでソート
            'order'          => 'ASC',        // 昇順
            'meta_type'      => 'DATE',       // meta_valueのデータ型を指定 (日付の場合)
            'meta_query'     => [
                [
                    'key'     => 'event_date', // カスタムフィールドのキー
                    'value'   => date('Y-m-d'), // 今日の日付
                    'compare' => '>=',          // 今日以降の日付
                    'type'    => 'DATE',        // データ型を指定
                ],
            ],
        ];

        // "ゲスト" の場合: (check02) OR (event_all_users=1) を表示
        $guest_all_users_ids = [];
        if ($member_rank === 'ゲスト') {
            $base_meta_query = $event_query_args['meta_query'];
            // check02 のイベントID
            $check02_ids = [];
            $q_check02 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $base_meta_query,
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]],
            ]);
            if ($q_check02->have_posts()) {
                $check02_ids = $q_check02->posts;
            }
            // 全員対象フラグのイベントID（カテゴリ問わず）
            $all_users_ids = [];
            $meta_all_users = $base_meta_query;
            $meta_all_users[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q_all_users = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all_users,
            ]);
            if ($q_all_users->have_posts()) {
                $all_users_ids = $q_all_users->posts;
            }

            $guest_ids = array_values(array_unique(array_merge($check02_ids, $all_users_ids)));
            if (!empty($guest_ids)) {
                // OR 条件をpost__inで表現し、カテゴリ制限は外す
                if (isset($event_query_args['tax_query'])) {
                    unset($event_query_args['tax_query']);
                }
                $event_query_args['post__in'] = $guest_ids;
            } else {
                // 何もなければ check02 のみ
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]];
            }
            // 次のタブ用に保持（カテゴリ別のときに必要なら intersect で利用）
            $guest_all_users_ids = $all_users_ids;
        }


        if (!empty($applied_event_ids)) {
            $event_query_args['post__in'] = $applied_event_ids; // 申し込まれていないイベントを取得
            $event_query = new WP_Query($event_query_args);
            $previous_month = null;
            $current_month = null;

            while ($event_query->have_posts()) {
                $event_query->the_post();
                $event_id = get_the_ID();
                $event_title = get_the_title();

                $event_date = get_post_meta($event_id, 'event_date', true);
                $event_date_override = get_post_meta($event_id, 'event_date_override', true);
                $formatted_date = '';

                $entried_icon = '';
                if (in_array($event_id, $applied_event_ids)) {
                    $entried_icon = '<div class="lmf-status_box"><span class="icon already">申込済み</span></div>';
                }
                if ($event_date_override) {
                    $formatted_date = $event_date_override;
                } else {
                    if (!empty($event_date)) {
                        $date = new DateTime($event_date);
                        // 整形した日付を生成
                        $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                        $current_month = $date->format('Y年n月');
                    }
                }

                // 月が変わったらラベルを挿入
                if ($previous_month !== $current_month) {
                    $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                    $previous_month = $current_month;
                }


                $html .= '<li>' . $entried_icon . '<a href="https://liff.line.me/' . $liff_id_entried_event . '?event_id=' . $event_id . '">';
                $html .= '<p class="data_box">' . $formatted_date . '</p>';
                $html .= '<h3 class="name">' . $event_title . '</h3>';
                // タグ
                $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
                $formatted_tag_icon = '';
                if ($tags && !is_wp_error($tags)) {
                    foreach ($tags as $tag) {
                        $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                        if (!$icon_class_name) {
                            $icon_class_name = 'icon_or';
                        }
                        // タグ名を <span> で囲む
                        $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                    }
                }
                $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
                $html .= '</a>';
                $html .= '</li>';
            }
            $html .= '</ul>';
            $html .= '</section>';
            wp_reset_postdata();

            // カテゴリーごと
            foreach ($categories as $category) {
                $event_query_args['tax_query'] = [
                    [
                        'taxonomy' => 'event_category',
                        'field'    => 'slug',
                        'terms'    => $category->slug,
                    ],
                ];
                $event_query = new WP_Query($event_query_args);
                $previous_month = null;
                $current_month = null;
                $html .= '<section class="section">';
                $html .= '<ul class="lmf-card_list">';
                if ($member_rank != 'ゲスト' || ($member_rank == 'ゲスト' && $category->slug == 'check02')) {
                    while ($event_query->have_posts()) {
                        $event_query->the_post();
                        $event_id = get_the_ID();
                        $event_title = get_the_title();


                        $event_date = get_post_meta($event_id, 'event_date', true);
                        $event_date_override = get_post_meta($event_id, 'event_date_override', true);
                        $formatted_date = '';
                        $entried_icon = '';
                        if (in_array($event_id, $applied_event_ids)) {
                            $entried_icon = '<div class="lmf-status_box"><span class="icon already">申込済み</span></div>';
                        }
                        if ($event_date_override) {
                            $formatted_date = $event_date_override;
                        } else {
                            if (!empty($event_date)) {
                                $date = new DateTime($event_date);
                                // 整形した日付を生成
                                $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                                $current_month = $date->format('Y年n月');
                            }
                        }
                        // 月が変わったらラベルを挿入
                        if ($previous_month !== $current_month) {
                            $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                            $previous_month = $current_month;
                        }


                        $html .= '<li>' . $entried_icon . '<a href="https://liff.line.me/' . $liff_id_entried_event . '?event_id=' . $event_id . '">';
                        $html .= '<p class="data_box">' . $formatted_date . '</p>';
                        $html .= '<h3 class="name">' . $event_title . '</h3>';
                        // タグ
                        $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
                        $formatted_tag_icon = '';
                        if ($tags && !is_wp_error($tags)) {
                            foreach ($tags as $tag) {
                                $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                                if (!$icon_class_name) {
                                    $icon_class_name = 'icon_or';
                                }
                                // タグ名を <span> で囲む
                                $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                            }
                        }
                        $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
                        $html .= '</a>';
                        $html .= '</li>';
                    }
                }
                $html .= '</ul>';
                $html .= '</section>';
                wp_reset_postdata();
            }
        }




        $html .= '</div>';
        $return['html'] = $html;

        header("Content-type: application/json; charset=UTF-8");
        echo json_encode($return);
    }

    /**
     * イベント一覧ページ
     * 全データを出力
     * @return void 
     */
    static function event_list()
    {
        $weekdays = get_weekdays();
        $html = '';
        $liff_id_event_schedule = get_option('liff_id_event_schedule');
        $accessToken = $_REQUEST['access_token'];
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        $line_id = $lineProfile['userId'];
        // line_user から user_id(postId) を取得
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if (!$line_user_query->have_posts()) {
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $line_user_query->the_post();
        $user_id = get_the_ID();
        $member_rank = get_post_meta($user_id, 'member_rank', true);
        wp_reset_postdata();


        // entry_history から申し込まれたイベント ID を取得
        $entry_history_query = new WP_Query([
            'post_type' => 'entry_history',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'user_id',
                    'value' => $user_id,
                    'compare' => '='
                ]
            ]
        ]);

        $applied_event_ids = [];
        while ($entry_history_query->have_posts()) {
            $entry_history_query->the_post();
            $applied_event_ids[] = get_post_meta(get_the_ID(), 'event_id', true);
        }

        wp_reset_postdata();

        // カテゴリーを取得
        $categories = get_categories(array(
            'taxonomy' => 'event_category', // カテゴリータクソノミー
            'hide_empty' => false,    // 投稿がないカテゴリーも表示
        ));

        // html生成
        $html .= '<input type="radio" name="rank_tab" id="tab_check01" class="vibtn" checked>';
        foreach ($categories as $index => $category) {
            $html .= '<input type="radio" name="rank_tab" id="tab_' . esc_attr($category->slug) . '" class="vibtn">';
        }
        $html .= '<ul class="lmf-tab_list">';
        $html .= '<li><label for="tab_check01">すべて</label></li>';
        foreach ($categories as $category) {
            $html .= '<li><label for="tab_' . esc_attr($category->slug) . '">' . esc_attr($category->name) . '</label></li>';
        }
        $html .= '</ul>';



        $html .= '<div class="lmf-tab_area">';
        $html .= '<section class="section">';
        $html .= '<ul class="lmf-card_list">';
        // カテゴリーすべてを取得
        // $event_query_args = [ 
        $event_query_args = [
            'post_type'      => 'event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'meta_key'       => 'event_date', // ソート基準となるカスタムフィールド
            'orderby'        => 'meta_value', // meta_valueでソート
            'order'          => 'ASC',        // 昇順
            'meta_type'      => 'DATE',       // meta_valueのデータ型を指定 (日付の場合)
            'meta_query'     => [
                [
                    'key'     => 'event_date', // カスタムフィールドのキー
                    'value'   => current_time('Y-m-d'), // 今日の日付
                    'compare' => '>=',          // 今日以降の日付
                    'type'    => 'DATE',        // データ型を指定
                ],
            ],
        ];
        // ゲスト: check02 OR event_all_users=1（カテゴリ無関係）
        if ($member_rank === 'ゲスト') {
            $ids_check02 = [];
            $q1 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $event_query_args['meta_query'],
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]],
            ]);
            if ($q1->have_posts()) { $ids_check02 = $q1->posts; }

            $ids_all_users = [];
            $meta_all = $event_query_args['meta_query'];
            $meta_all[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q2 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all,
            ]);
            if ($q2->have_posts()) { $ids_all_users = $q2->posts; }

            $ids = array_values(array_unique(array_merge($ids_check02, $ids_all_users)));
            if (!empty($ids)) {
                $event_query_args['post__in'] = $ids;
            } else {
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]];
            }
        }

        $event_query = new WP_Query($event_query_args);
        $previous_month = null;
        $current_month = null;
        while ($event_query->have_posts()) {
            $event_query->the_post();
            $event_id = get_the_ID();
            $event_title = get_the_title();
            $event_types = get_post_meta($event_id, 'event_types', true); // カスタムフィールド


            // $icon_class_name = 'icon';
            // if (!empty($icon_color)) {
            //     $icon_class_name .= '_' . $icon_color;
            // }
            $entried_icon = '';
            $event_types_raw = '';
            if (in_array($event_id, $applied_event_ids)) {
                $entried_icon = '<div class="lmf-status_box"><span class="icon already">申込済み</span></div>';
                // イベント申し込み履歴entry_historyのtypesを取得
                $entry_query = new WP_Query([
                    'post_type'      => 'entry_history',
                    'posts_per_page' => 1, // 複数可なら -1
                    'meta_query'     => [
                        [
                            'key'     => 'user_id',
                            'value'   => $user_id,
                            'compare' => '='
                        ],
                        [
                            'key'     => 'event_id',
                            'value'   => $event_id,
                            'compare' => '='
                        ]
                    ]
                ]);
                if ($entry_query->have_posts()) {
                    $entry_query->the_post();
                    $entry_post_id = get_the_ID();
                    // event_types_raw: 設問ごとの選択値をカンマで連結して返す
                    $selected = [];
                    $v1 = get_post_meta($entry_post_id, 'event_types', true);
                    $v2 = get_post_meta($entry_post_id, 'event_type2_answers', true);
                    $v3 = get_post_meta($entry_post_id, 'event_type3_answers', true);
                    $v4 = get_post_meta($entry_post_id, 'event_type4_answers', true);
                    foreach ([$v1, $v2, $v3, $v4] as $v) {
                        $v = is_string($v) ? trim($v) : '';
                        if ($v !== '') $selected[] = $v;
                    }
                    $event_types_raw = implode('・', $selected);
                    // 吹き出しのhtml
                }
                wp_reset_postdata();
            } elseif (empty($event_types)) {
                $entried_icon = '<div class="lmf-status_box"><span class="icon">募集前</span></div>';
            }
            $event_date = get_post_meta($event_id, 'event_date', true);
            $event_date_override = get_post_meta($event_id, 'event_date_override', true);
            $formatted_date = '';
            $date = new DateTime($event_date);
            $current_month = $date->format('Y年n月');
            if ($event_date_override) {
                $formatted_date = $event_date_override;
            } else {
                if (!empty($event_date)) {
                    // 整形した日付を生成
                    $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                }
            }
            // 月が変わったらラベルを挿入
            if ($previous_month !== $current_month) {
                $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                $previous_month = $current_month;
            }

            // 1ヶ月前までのイベントにはサムネイルを追加
            $thumbnail = '';
            $today = new DateTime(); // 今日の日付
            $today->setTime(0, 0, 0);
            $event_date_object = new DateTime($event_date);
            $event_date_object->setTime(0, 0, 0);
            // 30日後の計算
            $thirty_days_later = clone $today;
            $thirty_days_later->modify('+60 days');

            $show_thumbnail = ($event_date_object >= $today && $event_date_object <= $thirty_days_later);
            $thumbnail_url = get_the_post_thumbnail_url($event_id, 'full');
            if ($show_thumbnail) {
                $thumbnail = '<figure class="fig_box"><a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '"><img src="' . $thumbnail_url . '" alt=""></a></figure>';
            }

            $html .= '<li>' . $entried_icon . $thumbnail . '<a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '">';
            $html .= '<p class="data_box">' . $formatted_date . '</p>';
            $html .= '<h3 class="name">' . $event_title . '</h3>';

            // タグ
            $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
            // $term = get_queried_object();

            $formatted_tag_icon = '';
            if ($tags && !is_wp_error($tags)) {
                foreach ($tags as $tag) {
                    $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                    if (!$icon_class_name) {
                        $icon_class_name = 'icon_or';
                    }
                    // タグ名を <span> で囲む
                    $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                }
            }
            $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
            $html .= '</a>';
            if ($member_rank == '理事'):
                $html .= '<div class="lmf-card_bottom">';
                $html .= '<p class="lmf-link_box triangle bold right"><a href="https://lme-event.net/mosaka-vtu28U6Y/event-join-all?event_id=' . $event_id . '">出欠・チェックイン確認</a></p>';
                $html .= '</div>';
            endif;
            if (!empty($event_types_raw)):
                $html .= '<div class="lmf-card_bottom">';
                $html .= '<div class="lmf-fuki_box"><p class="text">' . $event_types_raw . '</p></div>';
                $html .= '</div>';
            endif;
            $html .= '</li>';
        }
        $html .= '</ul>';
        $html .= '</section>';
        wp_reset_postdata();

        // カテゴリーごと
        foreach ($categories as $category) {
            // タブごとの表示
            // カテゴリに属するID
            $ids_cat = [];
            $q_cat = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $event_query_args['meta_query'],
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => $category->slug,
                ]],
            ]);
            if ($q_cat->have_posts()) { $ids_cat = $q_cat->posts; }

            // 全員対象ID（カテゴリ無関係）
            $ids_all = [];
            $meta_all_tab = $event_query_args['meta_query'];
            $meta_all_tab[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q_all = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all_tab,
            ]);
            if ($q_all->have_posts()) { $ids_all = $q_all->posts; }

            if ($member_rank === 'ゲスト') {
                if ($category->slug === 'check02') {
                    // 例会タブはカテゴリの全件
                    if (!empty($ids_cat)) {
                        unset($event_query_args['tax_query']);
                        $event_query_args['post__in'] = $ids_cat;
                    } else {
                        // 該当なし
                        $event_query_args['post__in'] = [0];
                    }
                } else {
                    // それ以外のタブは カテゴリに属し かつ 全員対象 のみ（AND = intersection）
                    $ids_tab = array_values(array_intersect($ids_cat, $ids_all));
                    if (!empty($ids_tab)) {
                        unset($event_query_args['tax_query']);
                        $event_query_args['post__in'] = $ids_tab;
                    } else {
                        $event_query_args['post__in'] = [0];
                    }
                }
            } else {
                // 非ゲストは通常通りカテゴリで絞る
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => $category->slug,
                ]];
                if (isset($event_query_args['post__in'])) unset($event_query_args['post__in']);
            }
            $previous_month = null;
            $current_month = null;
            $event_query = new WP_Query($event_query_args);
            $html .= '<section class="section">';
            $html .= '<ul class="lmf-card_list">';
            if ($member_rank != 'ゲスト' || ($member_rank == 'ゲスト' && ($category->slug == 'check02' || $category->slug == 'check03'))) {
                while ($event_query->have_posts()) {
                    $event_query->the_post();
                    $event_id = get_the_ID();
                    $event_title = get_the_title();
                    $event_types = get_post_meta($event_id, 'event_types', true); // カスタムフィールド
                    $term = get_queried_object();
                    $icon_class_name = get_term_meta($term->term_id, 'icon_color', true);

                    // if (!empty($icon_color)) {
                    //     $icon_class_name .= '' . $icon_color;
                    // }
                    $entried_icon = '';
                    $event_types_raw = '';

                    if (in_array($event_id, $applied_event_ids)) {
                        $entried_icon = '<div class="lmf-status_box"><span class="icon' . $icon_class_name . ' already">申込済み</span></div>';
                        // イベント申し込み履歴entry_historyのtypesを取得
                        $entry_query = new WP_Query([
                            'post_type'      => 'entry_history',
                            'posts_per_page' => 1, // 複数可なら -1
                            'meta_query'     => [
                                [
                                    'key'     => 'user_id',
                                    'value'   => $user_id,
                                    'compare' => '='
                                ],
                                [
                                    'key'     => 'event_id',
                                    'value'   => $event_id,
                                    'compare' => '='
                                ]
                            ]
                        ]);
                        if ($entry_query->have_posts()) {
                            $entry_query->the_post();
                            $entry_post_id = get_the_ID();
                            // event_types_raw: 設問ごとの選択値をカンマで連結して返す
                            $selected = [];
                            $v1 = get_post_meta($entry_post_id, 'event_types', true);
                            $v2 = get_post_meta($entry_post_id, 'event_type2_answers', true);
                            $v3 = get_post_meta($entry_post_id, 'event_type3_answers', true);
                            $v4 = get_post_meta($entry_post_id, 'event_type4_answers', true);
                            foreach ([$v1, $v2, $v3, $v4] as $v) {
                                $v = is_string($v) ? trim($v) : '';
                                if ($v !== '') $selected[] = $v;
                            }
                            $event_types_raw = implode('・', $selected);
                            // 吹き出しのhtml
                        }
                        wp_reset_postdata();
                    } elseif (empty($event_types)) {
                        $entried_icon = '<div class="lmf-status_box"><span class="icon">募集前</span></div>';
                    }
                    $event_date = get_post_meta($event_id, 'event_date', true); // カスタムフィールド
                    $event_date_override = get_post_meta($event_id, 'event_date_override', true);
                    $formatted_date = '';
                    $date = new DateTime($event_date);
                    $current_month = $date->format('Y年n月');
                    if ($event_date_override) {
                        $formatted_date = $event_date_override;
                    } else {
                        if (!empty($event_date)) {
                            // 整形した日付を生成
                            $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                        }
                    }
                    // if (!empty($event_date)) {
                    //     $date = new DateTime($event_date);
                    //     // 整形した日付を生成
                    //     $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                    //     $current_month = $date->format('Y年n月');
                    // }
                    // 月が変わったらラベルを挿入
                    if ($previous_month !== $current_month) {
                        $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                        $previous_month = $current_month;
                    }
                    // 1ヶ月前までのイベントにはサムネイルを追加
                    $thumbnail = '';
                    $today = new DateTime(); // 今日の日付
                    $today->setTime(0, 0, 0);
                    $event_date_object = new DateTime($event_date);
                    $event_date_object->setTime(0, 0, 0);
                    // 30日後の計算
                    $thirty_days_later = clone $today;
                    $thirty_days_later->modify('+60 days');

                    $show_thumbnail = ($event_date_object >= $today && $event_date_object <= $thirty_days_later);
                    $thumbnail_url = get_the_post_thumbnail_url($event_id, 'full');
                    if ($show_thumbnail) {
                        $thumbnail = '<figure class="fig_box"><a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '"><img src="' . $thumbnail_url . '" alt=""></a></figure>';
                    }

                    $html .= '<li>' . $entried_icon . $thumbnail . '<a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '">';
                    $html .= '<p class="data_box">' . $formatted_date . '</p>';
                    $html .= '<h3 class="name">' . $event_title . '</h3>';
                    // タグ
                    $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
                    // $term = get_queried_object();
                    $formatted_tag_icon = '';
                    if ($tags && !is_wp_error($tags)) {
                        foreach ($tags as $tag) {
                            $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                            if (!$icon_class_name) {
                                $icon_class_name = 'icon_or';
                            }
                            // タグ名を <span> で囲む
                            $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                        }
                    }
                    $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
                    $html .= '</a>';
                    if ($member_rank == '理事'):
                        $html .= '<div class="lmf-card_bottom">';
                        $html .= '<p class="lmf-link_box triangle bold right"><a href="https://lme-event.net/mosaka-vtu28U6Y/event-join-all?event_id=' . $event_id . '">出欠・チェックイン確認</a></p>';
                        $html .= '</div>';
                    endif;
                    if (!empty($event_types_raw)):
                        $html .= '<div class="lmf-card_bottom">';
                        $html .= '<div class="lmf-fuki_box"><p class="text">' . $event_types_raw . '</p></div>';

                        $html .= '</div>';
                    endif;
                    $html .= '</li>';
                }
            }

            $html .= '</ul>';
            $html .= '</section>';
            wp_reset_postdata();
        }


        $html .= '</div>';
        $return['html'] = $html;

        header("Content-type: application/json; charset=UTF-8");
        echo json_encode($return);
    }

    /**
     * イベントアーカイブページ
     * 全データを出力
     * @return void 
     */
    static function event_archive()
    {
        $weekdays = get_weekdays();
        $html = '';
        $liff_id_event_schedule = get_option('liff_id_event_schedule');
        $accessToken = $_REQUEST['access_token'];
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        $line_id = $lineProfile['userId'];
        // line_user から user_id(postId) を取得
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if (!$line_user_query->have_posts()) {
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $line_user_query->the_post();
        $user_id = get_the_ID();
        $member_rank = get_post_meta($user_id, 'member_rank', true);
        wp_reset_postdata();


        // entry_history から申し込まれたイベント ID を取得
        $entry_history_query = new WP_Query([
            'post_type' => 'entry_history',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'user_id',
                    'value' => $user_id,
                    'compare' => '='
                ]
            ]
        ]);

        $applied_event_ids = [];
        while ($entry_history_query->have_posts()) {
            $entry_history_query->the_post();
            $applied_event_ids[] = get_post_meta(get_the_ID(), 'event_id', true);
        }

        wp_reset_postdata();

        // カテゴリーを取得
        $categories = get_categories(array(
            'taxonomy' => 'event_category', // カテゴリータクソノミー
            'hide_empty' => false,    // 投稿がないカテゴリーも表示
        ));

        // html生成
        $html .= '<input type="radio" name="rank_tab" id="tab_check01" class="vibtn" checked>';
        foreach ($categories as $index => $category) {
            $html .= '<input type="radio" name="rank_tab" id="tab_' . esc_attr($category->slug) . '" class="vibtn">';
        }
        $html .= '<ul class="lmf-tab_list">';
        $html .= '<li><label for="tab_check01">すべて</label></li>';
        foreach ($categories as $category) {
            $html .= '<li><label for="tab_' . esc_attr($category->slug) . '">' . esc_attr($category->name) . '</label></li>';
        }
        $html .= '</ul>';



        $html .= '<div class="lmf-tab_area">';
        $html .= '<section class="section">';
        $html .= '<ul class="lmf-card_list">';
        // カテゴリーすべてを取得
        // $event_query_args = [ 
        $event_query_args = [
            'post_type'      => 'event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'meta_key'       => 'event_date', // ソート基準となるカスタムフィールド
            'orderby'        => 'meta_value', // meta_valueでソート
            'order'          => 'DESC',        // 昇順
            'meta_type'      => 'DATE',       // meta_valueのデータ型を指定 (日付の場合)
            'meta_query'     => [
                [
                    'key'     => 'event_date', // カスタムフィールドのキー
                    'value'   => current_time('Y-m-d'), // 今日の日付
                    'compare' => '<',          // 今日以前の日付
                    'type'    => 'DATE',        // データ型を指定
                ],
            ],
        ];
        // ゲスト: check02 OR event_all_users=1（カテゴリ無関係）
        if ($member_rank === 'ゲスト') {
            $ids_check02 = [];
            $q1 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $event_query_args['meta_query'],
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]],
            ]);
            if ($q1->have_posts()) { $ids_check02 = $q1->posts; }

            $ids_all_users = [];
            $meta_all = $event_query_args['meta_query'];
            $meta_all[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q2 = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all,
            ]);
            if ($q2->have_posts()) { $ids_all_users = $q2->posts; }

            $ids = array_values(array_unique(array_merge($ids_check02, $ids_all_users)));
            if (!empty($ids)) {
                $event_query_args['post__in'] = $ids;
            } else {
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => 'check02',
                ]];
            }
        }

        $event_query = new WP_Query($event_query_args);
        $previous_month = null;
        $current_month = null;
        while ($event_query->have_posts()) {
            $event_query->the_post();
            $event_id = get_the_ID();
            $event_title = get_the_title();
            $event_types = get_post_meta($event_id, 'event_types', true); // カスタムフィールド


            // $icon_class_name = 'icon';
            // if (!empty($icon_color)) {
            //     $icon_class_name .= '_' . $icon_color;
            // }
            $entried_icon = '';
            $event_types_raw = '';
            if (in_array($event_id, $applied_event_ids)) {
                $entried_icon = '<div class="lmf-status_box"><span class="icon already">参加済み</span></div>';
                // イベント申し込み履歴entry_historyのtypesを取得
                $entry_post_id = self::find_event_checkin_post_id_by_title($user_id, $event_id);
                if ($entry_post_id) {
                    // event_types_raw: 設問ごとの選択値をカンマで連結して返す
                    $selected = [];
                    $v1 = get_post_meta($entry_post_id, 'event_types', true);
                    $v2 = get_post_meta($entry_post_id, 'event_type2_answers', true);
                    $v3 = get_post_meta($entry_post_id, 'event_type3_answers', true);
                    $v4 = get_post_meta($entry_post_id, 'event_type4_answers', true);
                    foreach ([$v1, $v2, $v3, $v4] as $v) {
                        $v = is_string($v) ? trim($v) : '';
                        if ($v !== '') $selected[] = $v;
                    }
                    $event_types_raw = implode('・', $selected);
                    // 吹き出しのhtml
                }
            } 
            $event_date = get_post_meta($event_id, 'event_date', true);
            $event_date_override = get_post_meta($event_id, 'event_date_override', true);
            $formatted_date = '';
            $date = new DateTime($event_date);
            $current_month = $date->format('Y年n月');
            if ($event_date_override) {
                $formatted_date = $event_date_override;
            } else {
                if (!empty($event_date)) {
                    // 整形した日付を生成
                    $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                }
            }
            // 月が変わったらラベルを挿入
            if ($previous_month !== $current_month) {
                $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                $previous_month = $current_month;
            }

            // 1ヶ月前までのイベントにはサムネイルを追加
            $thumbnail = '';
            $thumbnail_url = get_the_post_thumbnail_url($event_id, 'full');
            if ($thumbnail_url) {
                $thumbnail = '<figure class="fig_box"><a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '"><img src="' . $thumbnail_url . '" alt=""></a></figure>';
            }

            $html .= '<li>' . $entried_icon . $thumbnail . '<a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '">';
            $html .= '<p class="data_box">' . $formatted_date . '</p>';
            $html .= '<h3 class="name">' . $event_title . '</h3>';

            // タグ
            $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
            // $term = get_queried_object();

            $formatted_tag_icon = '';
            if ($tags && !is_wp_error($tags)) {
                foreach ($tags as $tag) {
                    $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                    if (!$icon_class_name) {
                        $icon_class_name = 'icon_or';
                    }
                    // タグ名を <span> で囲む
                    $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                }
            }
            $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
            $html .= '</a>';
            if ($member_rank == '理事'):
                $html .= '<div class="lmf-card_bottom">';
                $html .= '<p class="lmf-link_box triangle bold right"><a href="https://lme-event.net/mosaka-vtu28U6Y/event-join-all?event_id=' . $event_id . '">出欠・チェックイン確認</a></p>';
                $html .= '</div>';
            endif;
            if (!empty($event_types_raw)):
                $html .= '<div class="lmf-card_bottom">';
                $html .= '<div class="lmf-fuki_box"><p class="text">' . $event_types_raw . '</p></div>';
                $html .= '</div>';
            endif;
            $html .= '</li>';
        }
        $html .= '</ul>';
        $html .= '</section>';
        wp_reset_postdata();

        // カテゴリーごと
        foreach ($categories as $category) {
            // タブごとの表示
            // カテゴリに属するID
            $ids_cat = [];
            $q_cat = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $event_query_args['meta_query'],
                'tax_query'      => [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => $category->slug,
                ]],
            ]);
            if ($q_cat->have_posts()) { $ids_cat = $q_cat->posts; }

            // 全員対象ID（カテゴリ無関係）
            $ids_all = [];
            $meta_all_tab = $event_query_args['meta_query'];
            $meta_all_tab[] = [
                'key'     => 'event_all_users',
                'value'   => '1',
                'compare' => '=',
            ];
            $q_all = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'post_status'    => 'publish',
                'meta_query'     => $meta_all_tab,
            ]);
            if ($q_all->have_posts()) { $ids_all = $q_all->posts; }

            if ($member_rank === 'ゲスト') {
                if ($category->slug === 'check02') {
                    // 例会タブはカテゴリの全件
                    if (!empty($ids_cat)) {
                        unset($event_query_args['tax_query']);
                        $event_query_args['post__in'] = $ids_cat;
                    } else {
                        // 該当なし
                        $event_query_args['post__in'] = [0];
                    }
                } else {
                    // それ以外のタブは カテゴリに属し かつ 全員対象 のみ（AND = intersection）
                    $ids_tab = array_values(array_intersect($ids_cat, $ids_all));
                    if (!empty($ids_tab)) {
                        unset($event_query_args['tax_query']);
                        $event_query_args['post__in'] = $ids_tab;
                    } else {
                        $event_query_args['post__in'] = [0];
                    }
                }
            } else {
                // 非ゲストは通常通りカテゴリで絞る
                $event_query_args['tax_query'] = [[
                    'taxonomy' => 'event_category',
                    'field'    => 'slug',
                    'terms'    => $category->slug,
                ]];
                if (isset($event_query_args['post__in'])) unset($event_query_args['post__in']);
            }
            $previous_month = null;
            $current_month = null;
            $event_query = new WP_Query($event_query_args);
            $html .= '<section class="section">';
            $html .= '<ul class="lmf-card_list">';
            if ($member_rank != 'ゲスト' || ($member_rank == 'ゲスト' && ($category->slug == 'check02' || $category->slug == 'check03'))) {
                while ($event_query->have_posts()) {
                    $event_query->the_post();
                    $event_id = get_the_ID();
                    $event_title = get_the_title();
                    $event_types = get_post_meta($event_id, 'event_types', true); // カスタムフィールド
                    $term = get_queried_object();
                    $icon_class_name = get_term_meta($term->term_id, 'icon_color', true);

                    // if (!empty($icon_color)) {
                    //     $icon_class_name .= '' . $icon_color;
                    // }
                    $entried_icon = '';
                    $event_types_raw = '';

                    if (in_array($event_id, $applied_event_ids)) {
                        $entried_icon = '<div class="lmf-status_box"><span class="icon' . $icon_class_name . ' already">申込済み</span></div>';
                        // イベント申し込み履歴entry_historyのtypesを取得
                        $entry_query = new WP_Query([
                            'post_type'      => 'entry_history',
                            'posts_per_page' => 1, // 複数可なら -1
                            'meta_query'     => [
                                [
                                    'key'     => 'user_id',
                                    'value'   => $user_id,
                                    'compare' => '='
                                ],
                                [
                                    'key'     => 'event_id',
                                    'value'   => $event_id,
                                    'compare' => '='
                                ]
                            ]
                        ]);
                        if ($entry_query->have_posts()) {
                            $entry_query->the_post();
                            $entry_post_id = get_the_ID();
                            // event_types_raw: 設問ごとの選択値をカンマで連結して返す
                            $selected = [];
                            $v1 = get_post_meta($entry_post_id, 'event_types', true);
                            $v2 = get_post_meta($entry_post_id, 'event_type2_answers', true);
                            $v3 = get_post_meta($entry_post_id, 'event_type3_answers', true);
                            $v4 = get_post_meta($entry_post_id, 'event_type4_answers', true);
                            foreach ([$v1, $v2, $v3, $v4] as $v) {
                                $v = is_string($v) ? trim($v) : '';
                                if ($v !== '') $selected[] = $v;
                            }
                            $event_types_raw = implode('・', $selected);
                            // 吹き出しのhtml
                        }
                        wp_reset_postdata();
                    }
                    $event_date = get_post_meta($event_id, 'event_date', true); // カスタムフィールド
                    $event_date_override = get_post_meta($event_id, 'event_date_override', true);
                    $formatted_date = '';
                    $date = new DateTime($event_date);
                    $current_month = $date->format('Y年n月');
                    if ($event_date_override) {
                        $formatted_date = $event_date_override;
                    } else {
                        if (!empty($event_date)) {
                            // 整形した日付を生成
                            $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                        }
                    }
                    // if (!empty($event_date)) {
                    //     $date = new DateTime($event_date);
                    //     // 整形した日付を生成
                    //     $formatted_date = $date->format('Y年n月j日') . '（' . $weekdays[$date->format('w')] . '）';
                    //     $current_month = $date->format('Y年n月');
                    // }
                    // 月が変わったらラベルを挿入
                    if ($previous_month !== $current_month) {
                        $html .= '<h2 class="lmf-title02">' . $current_month . '</h2>';
                        $previous_month = $current_month;
                    }
                    // サムネイル表示
                    $thumbnail = '';

                    $thumbnail_url = get_the_post_thumbnail_url($event_id, 'full');
                    if ($thumbnail_url) {
                        $thumbnail = '<figure class="fig_box"><a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '"><img src="' . $thumbnail_url . '" alt=""></a></figure>';
                    }

                    $html .= '<li>' . $entried_icon . $thumbnail . '<a href="https://liff.line.me/' . $liff_id_event_schedule . '?event_id=' . $event_id . '">';
                    $html .= '<p class="data_box">' . $formatted_date . '</p>';
                    $html .= '<h3 class="name">' . $event_title . '</h3>';
                    // タグ
                    $tags = get_the_terms($event_id, 'event_tag'); // デフォルトのタグタクソノミー
                    // $term = get_queried_object();
                    $formatted_tag_icon = '';
                    if ($tags && !is_wp_error($tags)) {
                        foreach ($tags as $tag) {
                            $icon_class_name = get_term_meta($tag->term_id, 'icon_color', true);
                            if (!$icon_class_name) {
                                $icon_class_name = 'icon_or';
                            }
                            // タグ名を <span> で囲む
                            $formatted_tag_icon .= '<span class="icon ' . $icon_class_name . '">' . esc_html($tag->name) . '</span>';
                        }
                    }
                    $html .= '<div class="lmf-icon_box">' . $formatted_tag_icon . '</div>';
                    $html .= '</a>';
                    if ($member_rank == '理事'):
                        $html .= '<div class="lmf-card_bottom">';
                        $html .= '<p class="lmf-link_box triangle bold right"><a href="https://lme-event.net/mosaka-vtu28U6Y/event-join-all?event_id=' . $event_id . '">出欠・チェックイン確認</a></p>';
                        $html .= '</div>';
                    endif;
                    if (!empty($event_types_raw)):
                        $html .= '<div class="lmf-card_bottom">';
                        $html .= '<div class="lmf-fuki_box"><p class="text">' . $event_types_raw . '</p></div>';

                        $html .= '</div>';
                    endif;
                    $html .= '</li>';
                }
            }

            $html .= '</ul>';
            $html .= '</section>';
            wp_reset_postdata();
        }


        $html .= '</div>';
        $return['html'] = $html;

        header("Content-type: application/json; charset=UTF-8");
        echo json_encode($return);
    }

    /**
     * entry_request
     * @return void 
     */
    static function entry_request($request)
    {
        // print_r($_POST);
        // POSTデータを取得
        // $accessToken = $_POST['access_token'];
        // $event_id = $_POST['event_id'];

        // $event_types = isset($_POST['event_types']) && is_array($_POST['event_types']) ? implode(',', $_POST['event_types']) : '';
        // $comment = isset($_POST['comment']) ? $_POST['comment'] : '';

        $event_id = $request->get_param('event_id');
        $accessToken = $request->get_param('access_token');
        // 設問ごとに別で保存する（未選択/未送信OK）
        $event_types = is_string($request->get_param('event_types')) ? trim((string)$request->get_param('event_types')) : '';
        $event_absence_reason = $request->get_param('event_absence_reason');
        $event_type2_answers = is_string($request->get_param('event_type2_answers')) ? trim((string)$request->get_param('event_type2_answers')) : '';
        $event_type3_answers = is_string($request->get_param('event_type3_answers')) ? trim((string)$request->get_param('event_type3_answers')) : '';
        $event_type4_answers = is_string($request->get_param('event_type4_answers')) ? trim((string)$request->get_param('event_type4_answers')) : '';
        $comment = $request->get_param('comment');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            // 3. line_user が存在すれば postID を取得
            $line_user_post_id = $line_user_query->posts[0]->ID;
        } else {
            // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk

        }

        // 5. entry_history に user_id と event_id を保存
        $entry_post_id = wp_insert_post([
            'post_type' => 'entry_history',
            'post_title' => "User {$line_user_post_id} Event ID {$event_id}",
            'post_status' => 'publish',
        ]);

        // 関連データを保存
        update_post_meta($entry_post_id, 'user_id', $line_user_post_id);
        update_post_meta($entry_post_id, 'event_id', $event_id);
        update_post_meta($entry_post_id, 'event_types', $event_types);
        update_post_meta($entry_post_id, 'event_absence_reason', $event_absence_reason);
        update_post_meta($entry_post_id, 'event_type2_answers', $event_type2_answers);
        update_post_meta($entry_post_id, 'event_type3_answers', $event_type3_answers);
        update_post_meta($entry_post_id, 'event_type4_answers', $event_type4_answers);
        update_post_meta($entry_post_id, 'comment', $comment);

        // 6. 成功メッセージを返す
        echo json_encode(['status' => 'success', 'message' => 'Entry registered successfully']);
        exit;
    }

    /**
     * entry_request
     * @return void 
     */
    static function event_checkin($request)
    {
        // print_r($_POST);
        // POSTデータを取得
        // $accessToken = $_POST['access_token'];
        // $event_id = $_POST['event_id'];
        $event_id = $request->get_param('event_id');
        $user_id = $request->get_param('user_id');


        // アクセストークンが存在しない場合は終了
        // if (!$accessToken) {
        //     echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
        //     exit;
        // }

        // // 1. アクセストークンからLINEユーザーID（line_id）を取得
        // $lineProfile = self::get_line_profile($accessToken);
        // if (!$lineProfile || !isset($lineProfile['userId'])) {
        //     echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
        //     exit;
        // }
        // $line_id = $lineProfile['userId'];

        // // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        // $line_user_query = new WP_Query([
        //     'post_type' => 'line_user',
        //     'meta_query' => [
        //         [
        //             'key' => 'line_id',
        //             'value' => $line_id,
        //             'compare' => '='
        //         ]
        //     ]
        // ]);

        // if ($line_user_query->have_posts()) {
        //     // 3. line_user が存在すれば postID を取得
        //     $line_user_post_id = $line_user_query->posts[0]->ID;
        // } else {
        //     // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk

        // }

        // 5. entry_history に user_id と event_id を保存
        $entry_post_id = wp_insert_post([
            'post_type' => 'event_checkin',
            'post_title' => "User {$user_id} Event ID {$event_id}",
            'post_status' => 'publish',
        ]);

        // 関連データを保存
        update_post_meta($entry_post_id, 'user_id', $user_id);
        update_post_meta($entry_post_id, 'event_id', $event_id);

        // 6. 成功メッセージを返す
        echo json_encode(['status' => 'success', 'message' => 'Entry registered successfully']);
        exit;
    }

    /**
     * イベントにチェックイン済みかどうか
     * @param mixed $request 
     * @return never 
     */
    static function is_event_checkin($request)
    {
        $accessToken = $request->get_param('access_token');
        $event_id = (int)$request->get_param('event_id');
        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID']);
            exit;
        }
        $line_id = $lineProfile['userId'];

        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            $line_user_post_id = $line_user_query->posts[0]->ID;
        } else {
            // ユーザー登録されていない場合はnouserを返す
            echo json_encode(['status' => 'nouser']);
            exit;
        }
        wp_reset_postdata();
        // イベントに登録済みかどうか
        $event_checkin_post_id = self::find_event_checkin_post_id_by_title($line_user_post_id, $event_id);
        if ($event_checkin_post_id) {
            echo json_encode(['status' => 'checkined']);
            exit;
        } else {
            echo json_encode(['status' => 'success', 'user_id' => $line_user_post_id]);
            exit;
        }
    }

    static function _update_line_user($request)
    {
        $post_id = $request->get_param('post_id');
        // echo json_encode(['post_id' => $post_id]);
        // exit;

        if (is_array($_REQUEST)) {
            foreach ($_REQUEST as $key_name => $key_value) {
                if ($key_name == 'post_id') {
                    continue;
                }
                update_post_meta($post_id, $key_name, $key_value);
            }
        }

        echo json_encode(['status' => 'success']);
        exit;
    }

    static function update_line_user($request)
    {
        $post_id = $request->get_param('post_id');

        // 通常のmeta更新処理
        if (is_array($_REQUEST)) {
            foreach ($_REQUEST as $key_name => $key_value) {
                if ($key_name == 'post_id' || $key_name == 'thumbnail') {
                    continue;
                }
                update_post_meta($post_id, $key_name, $key_value);
            }
        }

        // 画像アップロード処理（存在する場合のみ）
        if (!empty($_FILES['thumbnail']) && !empty($_FILES['thumbnail']['tmp_name'])) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/media.php');
            require_once(ABSPATH . 'wp-admin/includes/image.php');

            $attachment_id = media_handle_upload('thumbnail', $post_id);

            if (!is_wp_error($attachment_id)) {
                set_post_thumbnail($post_id, $attachment_id); // アイキャッチとして登録
            } else {
                echo json_encode(['status' => 'error', 'message' => '画像アップロードに失敗しました']);
                exit;
            }
        }

        echo json_encode(['status' => 'success']);
        exit;
    }

    static function get_profile($request)
    {
        $accessToken = $request->get_param('access_token');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID' . print_r($lineProfile, true)]);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            $line_user_post_id = $line_user_query->posts[0]->ID;
            $name = get_post_meta($line_user_post_id, 'name', true);
            $sex = get_post_meta($line_user_post_id, 'sex', true);
            $campany_name = get_post_meta($line_user_post_id, 'campany_name', true);
            $tel = get_post_meta($line_user_post_id, 'tel', true);
            $email = get_post_meta($line_user_post_id, 'email', true);

            $html = '';
            $html .= '<div class="lmf-profile_block lmf-white_block">';
            $html .= '<dl class="lmf-info_list">' . PHP_EOL;
            $html .= '    <dt>名前</dt>' . PHP_EOL;
            $html .= '    <dd>' . $name . '</dd>' . PHP_EOL;
            $html .= '    <dt>性別</dt>' . PHP_EOL;
            $html .= '    <dd>' . $sex . '</dd>' . PHP_EOL;
            $html .= '    <dt>会社名</dt>' . PHP_EOL;
            $html .= '    <dd>' . $campany_name . '</dd>' . PHP_EOL;
            $html .= '    <dt>電話番号</dt>' . PHP_EOL;
            $html .= '    <dd>' . $tel . '</dd>' . PHP_EOL;
            $html .= '    <dt>メールアドレス</dt>' . PHP_EOL;
            $html .= '    <dd>' . $email . '</dd>' . PHP_EOL;
            $html .= '</dl>' . PHP_EOL;
            $html .= '</div>';
            $html .= '<p class="lmf-btn_box btn_gy btn_small"><a href="profile_update.php?user_id=' . $line_user_post_id . '">登録情報を修正する</a></p>';
            echo json_encode(['html' => $html]);
            exit;
        } else {
            echo json_encode(['status' => 'error', 'message' => 'User data is missing']);
            exit;
        }
    }

    static function get_mypage($request)
    {
        $member_type_options = [
            '会長',
            '事務局長',
			'事務局次長',
            '副会長',
            '委員長',
            '副委員長',
			'顧問',
            '幹事',
            '本部役員',
        ];
        $liff_id_event_schedule_history = get_option('liff_id_event_schedule_history');
        $liff_id_profile = get_option('liff_id_profile');

        $accessToken = $request->get_param('access_token');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID' . print_r($lineProfile, true)]);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            // 3. line_user が存在すれば postID を取得
            $line_user_post_id = $line_user_query->posts[0]->ID;
            $name = get_post_meta($line_user_post_id, 'name', true);
            $member_type_number = get_post_meta($line_user_post_id, 'member_type', true);
            $message = get_post_meta($line_user_post_id, 'message',true);
            $terms = wp_get_post_terms($line_user_post_id, 'line_user_category');
            if (!empty($terms) && !is_wp_error($terms)) {
                $line_user_category = $terms[0]->name;
            }


            // 出席状況の数を取得
            // 申し込み
            // 出席
            $entry_history_status = self::get_entry_status('entry_history', $line_user_post_id);
            $event_checkin_status = self::get_entry_status('event_checkin', $line_user_post_id);

            $event_categories = get_terms([
                'taxonomy'   => 'event_category',
                'hide_empty' => false,
            ]);

            $category_counts = [];
            $categories = [
                'check02',
                'check03',
                'check04'
            ];
            if (!empty($event_categories)) {
                foreach ($categories as $category) {
                    $count = new WP_Query([
                        'post_type'      => 'event',
                        'posts_per_page' => -1,
                        'tax_query'      => [
                            [
                                'taxonomy' => 'event_category',
                                'field'    => 'slug',
                                'terms'    => $category,
                            ],
                        ],
                    ]);
                    $category_counts[$category] = $count->found_posts;
                    wp_reset_postdata();
                }
            }

            $thumbnail = get_the_post_thumbnail_url($line_user_post_id, 'full');

            // html生成
            $html = '';
            if($thumbnail):
                $html .= '<figure class="fig_box"><img src="'.$thumbnail.'" alt=""></figure>';
            endif;
            if($line_user_category){
                $html .= '<div class="cate_box"><span class="text">'.$line_user_category.'</span></div>';
            }
            $html .= '<h2 class="name">' . $name . '</h2>' . PHP_EOL;
            if ($member_type_number):
                $member_type = $member_type_options[$member_type_number[0]];

                $html .= '<div class="lmf-icon_box center"><span class="icon">' . $member_type. '</span></div>' . PHP_EOL;
            endif;
            $html .= '<dl class="lmf-attendance_list">' . PHP_EOL;
            $html .= '    <dt>例会チェックイン状況</dt>' . PHP_EOL;
            $html .= '    <dd>' . $event_checkin_status['check02'] . '/' . $category_counts['check02'] . '</dd>' . PHP_EOL;
            $html .= '    <dt>勉強会チェックイン状況</dt>' . PHP_EOL;
            $html .= '    <dd>' . $event_checkin_status['check03'] . '/' . $category_counts['check03'] . '</dd>' . PHP_EOL;
            $html .= '    <dt>理事会チェックイン状況</dt>' . PHP_EOL;
            $html .= '    <dd>' . $event_checkin_status['check04'] . '/' . $category_counts['check04'] . '</dd>' . PHP_EOL;
            $html .= '</dl>' . PHP_EOL;
            $html .= '<ul class="lmf-whbar_list">' . PHP_EOL;
            $html .= '    <li><a href="https://liff.line.me/' . $liff_id_profile . '">登録情報</a></li>' . PHP_EOL;
            $html .= '    <li><a href="https://liff.line.me/' . $liff_id_event_schedule_history . '">申し込み済みイベント</a></li>' . PHP_EOL;
            $html .= '</ul>' . PHP_EOL;
            echo json_encode(['contents_mypage' => $html]);
            exit;
        } else {
            // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk
            echo json_encode(['status' => 'error', 'message' => 'User ID is not found']);
            exit;
        }
    }

    static function get_entry_status($entry_type, $user_id)
    {
        $entry_history_query = new WP_Query([
            'post_type'      => $entry_type,
            'posts_per_page' => -1,
            'meta_query'     => [
                [
                    'key'     => 'user_id',
                    'value'   => $user_id,
                    'compare' => '='
                ]
            ]
        ]);

        $event_ids = [];

        if ($entry_history_query->have_posts()) {
            while ($entry_history_query->have_posts()) {
                $entry_history_query->the_post();
                $event_ids[] = get_post_meta(get_the_ID(), 'event_id', true);
            }
        }
        wp_reset_postdata();

        // イベントがなければ空の配列を返す
        $return = [
            'check02' => 0,
            'check03' => 0,
            'check04' => 0,
        ];
        if (!empty($event_ids)) {
            // 2. event_id をもとに event の category を取得
            $event_category_count = [];

            $event_query = new WP_Query([
                'post_type'      => 'event',
                'posts_per_page' => -1,
                'post__in'       => $event_ids, // 取得したイベントのみ対象
            ]);


            if ($event_query->have_posts()) {
                while ($event_query->have_posts()) {
                    $event_query->the_post();
                    $categories = get_the_terms(get_the_ID(), 'event_category');

                    if (!empty($categories) && !is_wp_error($categories)) {
                        foreach ($categories as $category) {
                            $category_slug = $category->slug;
                            switch ($category_slug) {
                                case 'check02':
                                    $return['check02']++;
                                    break;
                                case 'check03':
                                    $return['check03']++;
                                    break;
                                case 'check04':
                                    $return['check04']++;
                                    break;
                                default:
                                    break;
                            }
                        }
                    }
                }
            }
            wp_reset_postdata();
        }
        return $return;
    }

    /**
     * accessTokenからline_idを取得しユーザーIDを取得する
     * entry_request
     * @return void 
     */
    static function get_user_id($request)
    {
        $event_id = $request->get_param('event_id');
        $accessToken = $request->get_param('access_token');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID' . print_r($lineProfile, true)]);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            // 3. line_user が存在すれば postID を取得
            $line_user_post_id = $line_user_query->posts[0]->ID;
        } else {
            // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk
            echo json_encode(['status' => 'error', 'message' => 'User ID is not found']);
            exit;
        }

        // 6. 成功メッセージを返す
        echo json_encode(['user_id' => $line_user_post_id]);
        exit;
    }

    /**
     * ユーザーが申し込み済みかどうか
     * @param mixed $request 
     * @return void 
     */
    static function is_user_entried($request)
    {
        $event_id = $request->get_param('event_id');
        $accessToken = $request->get_param('access_token');

        // アクセストークンが存在しない場合は終了
        if (!$accessToken) {
            echo json_encode(['status' => 'error', 'message' => 'Access token is missing']);
            exit;
        }

        // 1. アクセストークンからLINEユーザーID（line_id）を取得
        $lineProfile = self::get_line_profile($accessToken);
        if (!$lineProfile || !isset($lineProfile['userId'])) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to retrieve LINE user ID' . print_r($lineProfile, true)]);
            exit;
        }
        $line_id = $lineProfile['userId'];

        // 2. カスタム投稿タイプ line_user で line_id をキーに検索
        $line_user_query = new WP_Query([
            'post_type' => 'line_user',
            'meta_query' => [
                [
                    'key' => 'line_id',
                    'value' => $line_id,
                    'compare' => '='
                ]
            ]
        ]);

        if ($line_user_query->have_posts()) {
            // 3. line_user が存在すれば postID を取得
            $line_user_post_id = $line_user_query->posts[0]->ID;
        } else {
            // 会員登録ページへリダイレクト https://liff.line.me/2006629843-MgmjwJxk
            echo json_encode(['status' => 'error', 'message' => 'User ID is not found']);
            exit;
        }
        $member_rank = get_post_meta($line_user_post_id, 'member_rank', true);

        // 申し込み済みかどうかチェック
        // entry_history から申し込まれたイベント ID を取得
        $entry_history_query = new WP_Query([
            'post_type' => 'entry_history',
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'user_id',
                    'value' => $line_user_post_id,
                    'compare' => '='
                ],
                [
                    'key' => 'event_id',
                    'value' => $event_id,
                    'compare' => '='
                ]
            ]
        ]);
        $entry_link_html = '';
        $entried_icon_html = '';
        $event_types_raw = '';
        if (!$entry_history_query->have_posts()) {
            $liff_id_event_entry = get_option('liff_id_event_entry');
            $entry_link = 'https://liff.line.me/' . $liff_id_event_entry . '?event_id=' . $event_id;
            $entry_link_html = '<p class="lmf-btn_box"><a href="' . $entry_link . '">申し込みページへ移動</a></p>';
        } else {
            $entried_icon_html = '<div class="lmf-status_box"><span class="icon already">申込済み</span></div>';
            $entry_history_query->the_post();
            $entry_post_id = get_the_ID();
            // event_types_raw: 設問ごとの選択値をカンマで連結して返す
            $selected = [];
            $v1 = get_post_meta($entry_post_id, 'event_types', true);
            $v2 = get_post_meta($entry_post_id, 'event_type2_answers', true);
            $v3 = get_post_meta($entry_post_id, 'event_type3_answers', true);
            $v4 = get_post_meta($entry_post_id, 'event_type4_answers', true);
            foreach ([$v1, $v2, $v3, $v4] as $v) {
                $v = is_string($v) ? trim($v) : '';
                if ($v !== '') $selected[] = $v;
            }
            $event_types_raw = implode('・', $selected);
        }

        // 6. 成功メッセージを返す
        echo json_encode(['entry_link_html' => $entry_link_html, 'entried_icon_html' => $entried_icon_html, 'event_types_raw' => $event_types_raw, 'member_rank' => $member_rank]);
    }





    /**
     * richmenuのプロフィール表示
     */
    static function richmenu_profile()
    {
        $fields = [
            'line_id' => 'LINEID',
            'richmenu_id' => 'リッチメニュー',
            'sex' => '性別',
            'area' => '住んでいる地域',
            'point' => '所持ポイント数',
        ];
        $line_id = $_REQUEST['line_id'];
        $enabled_coupon = get_option('enabled_coupon');
        $coupon_expired_date = get_option('coupon_expired_date');

        $get_items = [];
        foreach ($fields as $input_name => $values) {
            array_push($get_items, $input_name);
        }


        // line_idで絞り込み
        $args = array(
            'post_type' => array('line_user'), //投稿タイプを指定
            'posts_per_page' => '-1', //取得する投稿件数を指定
            'meta_key' => 'line_id', //カスタムフィールドのキーを指定
            'meta_value' => $line_id, //カスタムフィールドの値を指定
            'orderby' => 'meta_value', //ソートの基準を指定
            'order' => 'asc' //ソート方法を指定（昇順：asc, 降順：desc）
        );
        $the_query = new WP_Query($args);
        if ($the_query->have_posts()) {
            while ($the_query->have_posts()) {
                $return = [];
                $the_query->the_post();
                $post_id = get_the_ID();
                $name = get_the_title($post_id);
                $return['user_id'] = $post_id;
                $return['name'] = $name;
                foreach ($get_items as $item) {
                    //                    echo 'item='.get_post_meta($post_id,$item);
                    $item_value = get_post_meta($post_id, $item);

                    if (isset($item_value[0])) {
                        $return[$item] = $item_value[0];
                    }
                }

                // 更新日取得
                $modified_date = get_the_modified_date('Y年n月j日（D）H時i分');
                $return['modified_date'] = $modified_date;

                // 投稿日取得
                $post_date = get_the_time('Y年n月j日（D）H時i分');
                $return['post_date'] = $post_date;

                // qrcode
                $options = new QROptions([
                    // ここにオプション値
                    'eccLevel' => QRCode::ECC_L,
                    'outputType' => QRCode::OUTPUT_MARKUP_SVG,
                    'scale' => 3
                ]);
                // $qrcode = new QRCode($options);
                // // $path = storage_path('qrcode_2.png');
                // $url = 'https://lsm-app.com/sakuratessen/line_user/'.$line_id.'/';
                // $qr_data = $qrcode->render($url);
                // $qrcode = (new QRCode($options))->render('https://caldo-hair.com/contents/wp-admin/post.php?post='.$post_id.'&action=edit');

                // $return['qrcode'] = $qr_data;

                if ($enabled_coupon) {
                    $post_date = get_post_time('Y-m-d');
                    $coupon_expired_date = $coupon_expired_date ? $coupon_expired_date : 45;
                    //                $return['coupon'] = $post_date;
                    $return['coupon'] = date('Y年m月d日', strtotime('+' . $coupon_expired_date . ' day', strtotime($post_date)));
                }


                header("Content-type: application/json; charset=UTF-8");
                echo json_encode($return);
                //                wp_die();
                exit;
            }
        } else {
            echo json_encode([]);
            exit;
        }
    }

    /**
     * richmenuのプロフィール表示
     */
    static function point_card()
    {
        $fields = [
            'line_id' => 'LINEID',
            'richmenu_id' => 'リッチメニュー',
            'point' => '所持ポイント数',
        ];
        $line_id = $_REQUEST['line_id'];
        $enabled_coupon = get_option('enabled_coupon');
        $coupon_expired_date = get_option('coupon_expired_date');

        $get_items = [];
        foreach ($fields as $input_name => $values) {
            array_push($get_items, $input_name);
        }


        // line_idで絞り込み
        $args = array(
            'post_type' => array('line_user'), //投稿タイプを指定
            'posts_per_page' => '1', //取得する投稿件数を指定
            'meta_key' => 'line_id', //カスタムフィールドのキーを指定
            'meta_value' => $line_id, //カスタムフィールドの値を指定
            'orderby' => 'meta_value', //ソートの基準を指定
            'order' => 'asc' //ソート方法を指定（昇順：asc, 降順：desc）
        );
        $the_query = new WP_Query($args);
        if ($the_query->have_posts()) {
            while ($the_query->have_posts()) {
                $return = [];
                $the_query->the_post();
                $post_id = get_the_ID();
                $name = get_the_title($post_id);
                $return['name'] = $name;
                foreach ($get_items as $item) {
                    //                    echo 'item='.get_post_meta($post_id,$item);
                    $item_value = get_post_meta($post_id, $item);

                    if (isset($item_value[0])) {
                        $return[$item] = $item_value[0];
                    }
                }

                // 更新日取得
                $modified_date = get_the_modified_date('Y年n月j日（D）H時i分');
                $return['modified_date'] = $modified_date;

                // 投稿日取得
                $post_date = get_the_time('Y年n月j日（D）H時i分');
                $return['post_date'] = $post_date;

                // ポイント利用期限取得
                $point_limit_date = get_post_meta($post_id, 'point_limit_date', true);
                if (!$point_limit_date) {
                    $point_limit_date = '最終ポイント付与後 1 年';
                } else {
                    $point_limit_date = '有効期限　' . $point_limit_date;
                }
                $return['point_limit_date'] = $point_limit_date;


                if ($enabled_coupon) {
                    $post_date = get_post_time('Y-m-d');
                    $coupon_expired_date = $coupon_expired_date ? $coupon_expired_date : 45;
                    //                $return['coupon'] = $post_date;
                    $return['coupon'] = date('Y年m月d日', strtotime('+' . $coupon_expired_date . ' day', strtotime($post_date)));
                }

                // 最近訪れた店舗
                // point_historyから取得
                $point_history_html = '';
                $point_history_args = array(
                    'post_type' => array('point_history'), //投稿タイプを指定
                    'posts_per_page' => '3', //取得する投稿件数を指定
                    'meta_key' => 'user_id', //カスタムフィールドのキーを指定
                    'meta_value' => $post_id, //カスタムフィールドの値を指定
                    'orderby' => 'date', //ソートの基準を指定
                    'order' => 'desc' //ソート方法を指定（昇順：asc, 降順：desc）
                );
                $point_history_the_query = new WP_Query($point_history_args);
                if ($point_history_the_query->have_posts()) {
                    $point_history_html .= '<div class="lmf-visited_block lmf-white_block">
                    <ul class="lmf-shop_list">';
                    while ($point_history_the_query->have_posts()) {
                        $point_history_the_query->the_post();
                        $point_history_id = get_the_ID();
                        $store_id = get_post_meta($point_history_id, 'store_id', true);
                        $store_name = get_post_meta($store_id, 'store_name', true);
                        $homepage = get_post_meta($store_id, 'homepage', true);
                        if ($homepage) {
                            $homepage = '<li class="web"><a href="' . $homepage . '"><span>&nbsp;</span></a></li>';
                        }
                        $instagram = get_post_meta($store_id, 'instagram', true);
                        if ($instagram) {
                            $instagram = '<li class="insta"><a href="' . $instagram . '"><span>&nbsp;</span></a></li>';
                        }
                        $official_line = get_post_meta($store_id, 'official_line', true);
                        if ($official_line) {
                            $official_line = '<li class="line"><a href="' . $official_line . '"><span>&nbsp;</span></a></li>';
                        }
                        $store_image = get_the_post_thumbnail_url($store_id, 'full');
                        if (!$store_image) {
                            $store_image = './image/front/no_img400.jpg';
                        }
                        $post_date = get_the_date('Y年m月d日 H:i', $post_id);


                        // html生成
                        $point_history_html = '<li>
                        <div class="inner">
                            <figure class="fig_box "><img src="' . $store_image . '" alt=""></figure>
                            <div class="info_box">
                                <h3 class="name">' . $store_name . '</h3>
                                <ul class="sns_list sns">
                                    ' . $official_line
                            . $instagram
                            . $homepage . '
                                </ul>
                            </div>
                        </div>
                    </li>';

                        header("Content-type: application/json; charset=UTF-8");

                        //                wp_die();

                    }
                    $point_history_html .= '</ul>
                    </div>';
                    wp_reset_postdata();
                    $return['point_history_html'] = $point_history_html;
                } else {
                    $point_history_html .= '';
                }



                header("Content-type: application/json; charset=UTF-8");
                echo json_encode($return);
                //                wp_die();
                exit;
            }
        } else {
            echo json_encode([]);
            exit;
        }
    }

    /**
     * ポイント付与履歴
     */
    static function point_history()
    {
        $line_id = $_REQUEST['line_id'];
        $fullname = '';
        $now_point = 0;

        $html = '<section class="lmf-content">';

        // line_idから個人情報取得
        $args_line_user = [
            'post_type' => array('line_user'), //投稿タイプを指定
            'posts_per_page' => '-1', //取得する投稿件数を指定
            'meta_key' => 'line_id', //カスタムフィールドのキーを指定
            'meta_value' => $line_id, //カスタムフィールドの値を指定
            'orderby' => 'meta_value', //ソートの基準を指定
            'order' => 'asc' //ソート方法を指定（昇順：asc, 降順：desc）
        ];
        $line_user_query = new WP_Query($args_line_user);
        if ($line_user_query->have_posts()) {
            while ($line_user_query->have_posts()) {
                $line_user_query->the_post();
                $line_user_post_id = get_the_ID();
                $fullname = get_post_meta($line_user_post_id, 'fullname', true);
                $now_point = get_post_meta($line_user_post_id, 'point', true);
            }
            wp_reset_postdata();
        }
        $html .= '
        <div class="lmf-user_block">
        <div class="point_box">
            <em class="label">保有ポイント</em>
            <b class="points"><span class="point">' . $now_point . '</span><span class="unit">pt</span></b>
        </div>
    </div>
    ';



        // line_idで絞り込み
        $args = array(
            'post_type' => array('point_history'), //投稿タイプを指定
            'posts_per_page' => '-1', //取得する投稿件数を指定
            'meta_key' => 'user_id', //カスタムフィールドのキーを指定
            'meta_value' => $line_user_post_id, //カスタムフィールドの値を指定
            'orderby' => 'date', //ソートの基準を指定
            'order' => 'desc' //ソート方法を指定（昇順：asc, 降順：desc）
        );
        $the_query = new WP_Query($args);
        if ($the_query->have_posts()) {
            $html .= '<div class="lmf-record_block lmf-white_block">
            <ul class="lmf-record_list">';
            while ($the_query->have_posts()) {
                $return = [];
                $the_query->the_post();
                $post_id = get_the_ID();
                $point_number = get_post_meta($post_id, 'point_number', true);
                $point_type = get_post_meta($post_id, 'point_type', true);
                $store_id = get_post_meta($post_id, 'store_id', true);
                $store_name = get_post_meta($store_id, 'store_name', true);
                $post_date = get_the_date('Y年m月d日 H:i', $post_id);
                if ($point_type == '付与') {
                    $get_or_use_class = 'get';
                    $point_number = '+' . $point_number;
                } else {
                    $get_or_use_class = 'use';
                    $point_number = '-' . $point_number;
                }

                // html生成
                $html .= '<li class="' . $get_or_use_class . '">';
                $html .= '<span class="icon">ポイント' . $point_type . '</span>';
                $html .= '<em class="data">' . $post_date . '</em>';
                $html .= '<b class="title">' . $store_name . '</b>';
                $html .= '<p class="point">' . $point_number . 'pt</p>';
                $html .= '</li>';

                header("Content-type: application/json; charset=UTF-8");

                //                wp_die();

            }
            $html .= '</ul>
			</div>
		</section>';
            wp_reset_postdata();
        } else {
            $html .= '<p>ポイント付与履歴が取得できませんでした</p>';
        }
        echo $html;
        exit;
    }



    /**
     * LINEプロフィールを取得する
     *
     * @param string $accessToken アクセストークン
     * @return array|null LINEプロフィール情報
     */
    static function get_line_profile($accessToken)
    {
        $url = 'https://api.line.me/v2/profile';
        $headers = [
            'Authorization: Bearer ' . $accessToken,
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        curl_close($ch);

        if ($response) {
            return json_decode($response, true);
        }

        return null;
    }

    static function get_latest_point_info()
    {

        $line_id = $_REQUEST['line_id'];
        $enabled_coupon = get_option('enabled_coupon');
        $coupon_expired_date = get_option('coupon_expired_date');

        // line_idからユーザーIDを取得
        $args = array(
            'post_type' => array('line_user'), //投稿タイプを指定
            'posts_per_page' => '1', //取得する投稿件数を指定
            'meta_key' => 'line_id', //カスタムフィールドのキーを指定
            'meta_value' => $line_id, //カスタムフィールドの値を指定
            'orderby' => 'date', //投稿の日付を基準にソート
            'order' => 'desc' //最新の投稿を取得するために降順にソート
        );
        $the_query = new WP_Query($args);
        if ($the_query->have_posts()) {
            while ($the_query->have_posts()) {
                $the_query->the_post();
                $user_id = get_the_ID();
            }
        } else {
            echo 'ERROR';
            exit;
        }



        wp_reset_postdata();

        // user_idからポイント履歴の一番最新情報を取得
        // line_idで絞り込み
        $args = array(
            'post_type' => array('point_history'), //投稿タイプを指定
            'posts_per_page' => '1', //取得する投稿件数を指定
            'orderby' => 'date', //投稿の日付を基準にソート
            'order' => 'desc', //最新の投稿を取得するために降順にソート
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'key' => 'user_id', // user_id フィールド
                    'value' => $user_id, // 特定の user_id を指定
                    'compare' => '='
                ),
                array(
                    'key' => 'point_type', // point_type フィールド
                    'value' => '付与', // '付与' を指定
                    'compare' => '='
                )
            )
        );
        $the_query = new WP_Query($args);
        if ($the_query->have_posts()) {
            while ($the_query->have_posts()) {
                $return = [];
                $the_query->the_post();
                $post_point_history_id = get_the_ID();
                $point_number = get_post_meta($post_point_history_id, 'point_number', true);
                $store_id = get_post_meta($post_point_history_id, 'store_id', true);
                // $user_id = get_post_meta($post_point_history_id,'user_id',true);
                $point_rate = get_post_meta($post_point_history_id, 'point_rate', true);
                $price = get_post_meta($post_point_history_id, 'price', true);
                $store_name = get_post_meta($store_id, 'store_name', true);
                $message = get_post_meta($store_id, 'message', true);
                $display_button = get_post_meta($store_id, 'display_button', true);

                $return['latest_point'] = $point_number;
                $return['store_id'] = $store_id;
                $return['latest_point_rate'] = $point_rate;
                $return['latest_price'] = $price;
                $return['latest_store_name'] = $store_name;
                $return['latest_message'] = $message;
                $cta_button = '';
                switch ($display_button) {
                    case 'homepage':
                        $cta_url = get_post_meta($store_id, 'homepage', true);
                        $cta_button = '<p class="lmf-btn_box btn_line">
                        <a href="' . $cta_url . '"><span class="text">WEBサイトへアクセス</span></a>
                    </p>';
                        break;

                    case 'instagram':
                        $cta_url = get_post_meta($store_id, 'instagram', true);
                        $cta_button = '<p class="lmf-btn_box btn_line">
                        <a href="' . $cta_url . '"><span class="text">インスタグラムをフォロー</span></a>
                    </p>';
                        break;

                    case 'official_line':
                        $cta_url = get_post_meta($store_id, 'official_line', true);
                        $cta_button = '<p class="lmf-btn_box btn_line">
                        <a href="' . $cta_url . '"><span class="text">LINEでお友達登録</span></a>
                    </p>';
                        break;

                    default:
                        break;
                }
                $return['latest_cta_button'] = $cta_button;



                // 更新日取得
                $modified_date = get_the_modified_date('Y年n月j日（D）H時i分');
                $return['modified_date'] = $modified_date;

                // 投稿日取得
                $post_date = get_the_time('Y年n月j日（D）H時i分');
                $return['post_date'] = $post_date;

                // qrcode
                $options = new QROptions([
                    'eccLevel' => QRCode::ECC_L,
                    'outputType' => QRCode::OUTPUT_MARKUP_SVG, // SVG形式で出力
                    'scale' => 3
                ]);
                // $qrcode = new QRCode($options);
                // $path = storage_path('qrcode_2.png');
                // $url = plugins_url('store/give_point.php', dirname(__FILE__) . '/line-members/') . '?line_id=' . $line_id;
                // $qrcode = (new QRCode($options))->render($url);
                // $qrcode = (new QRCode($options))->render('https://caldo-hair.com/contents/wp-admin/post.php?post='.$post_id.'&action=edit');

                // $return['qrcode'] = $qrcode;

                if ($enabled_coupon) {
                    $post_date = get_post_time('Y-m-d');
                    $coupon_expired_date = $coupon_expired_date ? $coupon_expired_date : 45;
                    //                $return['coupon'] = $post_date;
                    $return['coupon'] = date('Y年m月d日', strtotime('+' . $coupon_expired_date . ' day', strtotime($post_date)));
                }


                header("Content-type: application/json; charset=UTF-8");
                echo json_encode($return);
                //                wp_die();
                exit;
            }
        } else {
            echo json_encode([]);
            exit;
        }
    }

    static function point_use()
    {
        $use_point = (int)$_GET['use_point'];
        $store_id = (int)$_GET['store_id'];
        $user_id = (int)$_GET['user_id'];
        $fullname = '';
        $now_point = 0;

        // ユーザー情報取得
        $fullname = get_post_meta($user_id, 'fullname', true);
        $now_point = (int)get_post_meta($user_id, 'point', true);

        // ポイントが足りるか確認
        if ($now_point < $use_point) {
            echo 'error: insufficient points';
            exit;
        }

        // 所持ポイント数を更新
        $now_point -= $use_point;
        update_post_meta($user_id, 'point', $now_point);
        // ポイント有効期限を登録
        // $one_year_later = date_i18n( 'Y-m-d', strtotime('+1 year') );
        // update_post_meta($user_id,'point_limit_date',$one_year_later);

        // お店のポイントも更新
        $store_point = (int)get_post_meta($store_id, 'store_point', true);
        $store_name = get_post_meta($store_id, 'store_name', true);
        $store_point += $use_point;
        update_post_meta($store_id, 'store_point', $store_point); // 修正済み

        // ポイント履歴を追加
        $point_history_post = array(
            'post_title' => $store_name,
            'post_type' => 'point_history',
            'post_content' => '',
            'post_status' => 'publish', //公開ステータス
        );

        $point_history_post_id = wp_insert_post($point_history_post, true);
        if (is_wp_error($point_history_post_id)) {
            echo 'error: failed to insert post' . ' store_id=' . $store_id;
            exit;
        }

        update_post_meta($point_history_post_id, 'point_number', $use_point);
        update_post_meta($point_history_post_id, 'user_id', $user_id);
        update_post_meta($point_history_post_id, 'store_id', $store_id);
        update_post_meta($point_history_post_id, 'point_type', '使用');

        echo 'success';
        exit;
    }


    /*static function check_permission_callback()
    {
        return current_user_can('publish_posts');
    }*/


    /**
     * エンド出力
     */
    static function set_js_params()
    {
?>
        <script>
            let ajaxUrl = '<?php echo esc_html(admin_url('admin-ajax.php')); ?>';
        </script>
<?php
    }

    /**
     * rest_apiセット
     * @return void 
     */
    static function set_rest_api()
    {
        $endpoint_functions = self::$endpoint_functions;
        foreach ($endpoint_functions as $function_name) {
            $postOrGet = 'GET';
            if ($function_name == 'entry_request' || $function_name == 'event_checkin' || $function_name == 'update_line_user') {
                $postOrGet = 'POST';
            }
            register_rest_route('wp/v2', '/' . $function_name, [
                'methods' => $postOrGet,
                'permission_callback' => '__return_true',
                'callback' => ['endpoints', $function_name],
            ]);
        }
    }


    static function add_cors_http_header()
    {
        header("Access-Control-Allow-Origin: *");
    }

    /**
     * line api エラー時の処理 エラーログに残す
     * @return void 
     */
    static function line_api_error()
    {
        $post_type = 'error_log';
        $now_date = date_i18n('Y-m-d H:i:s');
        $error_message = $_REQUEST['error_message'];
        $error_action = $_REQUEST['error_action'];
        $title = 'error-' . $now_date;

        // データ挿入
        $error_log__post = array(
            'post_title' => $title,
            'post_type' => $post_type,
            'post_content' => '',
            'post_status' => 'publish', //公開ステータス
        );
        $error_log_id = wp_insert_post($error_log__post, true);

        // meta情報更新
        update_post_meta($error_log_id, 'error_log_date', $now_date);
        update_post_meta($error_log_id, 'error_action', $error_action);
        update_post_meta($error_log_id, 'error_message', $error_message);
    }
}
