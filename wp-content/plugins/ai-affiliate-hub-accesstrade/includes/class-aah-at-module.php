<?php
if (!defined('ABSPATH')) { exit; }

class AAH_AT_Module {
    private static $instance = null;
    private $campaigns;
    private $products;
    private $logs;
    private $option = 'aah_at_settings';

    public static function instance() {
        if (self::$instance === null) { self::$instance = new self(); }
        return self::$instance;
    }

    public function __construct() {
        global $wpdb;
        $this->campaigns = $wpdb->prefix . 'aah_at_campaigns';
        $this->products  = $wpdb->prefix . 'aah_at_products';
        $this->logs      = $wpdb->prefix . 'aah_at_sync_logs';

        add_action('admin_menu', array($this, 'admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_post_aah_at_sync_campaigns', array($this, 'handle_sync_campaigns'));
        add_action('admin_post_aah_at_sync_products', array($this, 'handle_sync_products'));
        add_action('admin_post_aah_at_import_csv', array($this, 'handle_import_csv'));
        add_action('admin_post_aah_at_create_reviews', array($this, 'handle_create_reviews'));
        add_action('aah_at_scheduled_sync', array($this, 'scheduled_sync'));
        add_filter('cron_schedules', array($this, 'cron_schedules'));
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $prefix = $wpdb->prefix;
        $sql1 = "CREATE TABLE {$prefix}aah_at_campaigns (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            campaign_id VARCHAR(100) NOT NULL,
            campaign_name VARCHAR(255) NOT NULL DEFAULT '',
            merchant VARCHAR(150) NOT NULL DEFAULT '',
            approval VARCHAR(30) NOT NULL DEFAULT '',
            campaign_status TINYINT NOT NULL DEFAULT 0,
            category VARCHAR(190) NOT NULL DEFAULT '',
            sub_category VARCHAR(190) NOT NULL DEFAULT '',
            campaign_type VARCHAR(50) NOT NULL DEFAULT '',
            campaign_url TEXT NULL,
            logo_url TEXT NULL,
            description LONGTEXT NULL,
            start_time DATETIME NULL,
            end_time DATETIME NULL,
            raw_json LONGTEXT NULL,
            last_synced_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY campaign_id (campaign_id),
            KEY merchant (merchant),
            KEY approval_status (approval,campaign_status)
        ) $charset;";
        $sql2 = "CREATE TABLE {$prefix}aah_at_products (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(30) NOT NULL DEFAULT 'accesstrade',
            external_product_id VARCHAR(190) NOT NULL,
            merchant VARCHAR(150) NOT NULL DEFAULT '',
            campaign_id VARCHAR(100) NULL,
            campaign_name VARCHAR(255) NULL,
            product_name TEXT NOT NULL,
            product_description LONGTEXT NULL,
            product_image TEXT NULL,
            original_url TEXT NULL,
            affiliate_url TEXT NULL,
            sku VARCHAR(190) NULL,
            category_name VARCHAR(190) NULL,
            original_price DECIMAL(18,2) NULL,
            discount_price DECIMAL(18,2) NULL,
            discount_rate DECIMAL(10,2) NULL,
            status_discount TINYINT NULL,
            source_updated_at VARCHAR(80) NULL,
            raw_json LONGTEXT NULL,
            review_post_id BIGINT UNSIGNED NULL,
            review_status VARCHAR(30) NOT NULL DEFAULT 'not_created',
            last_synced_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_product (source,external_product_id),
            KEY merchant (merchant),
            KEY campaign_id (campaign_id),
            KEY review_status (review_status)
        ) $charset;";
        $sql3 = "CREATE TABLE {$prefix}aah_at_sync_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_type VARCHAR(50) NOT NULL,
            status VARCHAR(20) NOT NULL,
            message TEXT NULL,
            items_total INT UNSIGNED NOT NULL DEFAULT 0,
            items_success INT UNSIGNED NOT NULL DEFAULT 0,
            items_failed INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY job_type (job_type),
            KEY created_at (created_at)
        ) $charset;";
        dbDelta($sql1); dbDelta($sql2); dbDelta($sql3);
        if (!wp_next_scheduled('aah_at_scheduled_sync')) {
            wp_schedule_event(time() + 300, 'aah_at_12_hours', 'aah_at_scheduled_sync');
        }
    }

    public static function deactivate() {
        $timestamp = wp_next_scheduled('aah_at_scheduled_sync');
        if ($timestamp) { wp_unschedule_event($timestamp, 'aah_at_scheduled_sync'); }
    }

    public function cron_schedules($schedules) {
        $schedules['aah_at_12_hours'] = array('interval' => 12 * HOUR_IN_SECONDS, 'display' => 'Every 12 hours');
        return $schedules;
    }

    public function admin_menu() {
        add_menu_page('ACCESSTRADE', 'ACCESSTRADE', 'manage_options', 'aah-accesstrade', array($this, 'render_page'), 'dashicons-networking', 58);
    }

    public function register_settings() {
        register_setting('aah_at_settings_group', $this->option, array($this, 'sanitize_settings'));
    }

    public function sanitize_settings($input) {
        $out = array();
        $out['api_key'] = isset($input['api_key']) ? sanitize_text_field($input['api_key']) : '';
        $out['api_base'] = isset($input['api_base']) ? esc_url_raw($input['api_base']) : 'https://api.accesstrade.vn';
        $out['utm_source'] = isset($input['utm_source']) ? sanitize_text_field($input['utm_source']) : 'website';
        $out['utm_medium'] = isset($input['utm_medium']) ? sanitize_text_field($input['utm_medium']) : 'affiliate';
        $out['utm_campaign'] = isset($input['utm_campaign']) ? sanitize_text_field($input['utm_campaign']) : '';
        $out['auto_create_reviews'] = !empty($input['auto_create_reviews']) ? 1 : 0;
        return $out;
    }

    private function settings() {
        $defaults = array('api_key'=>'', 'api_base'=>'https://api.accesstrade.vn', 'utm_source'=>'website', 'utm_medium'=>'affiliate', 'utm_campaign'=>'', 'auto_create_reviews'=>0);
        return wp_parse_args(get_option($this->option, array()), $defaults);
    }

    public function render_page() {
        if (!current_user_can('manage_options')) { return; }
        global $wpdb;
        $s = $this->settings();
        $campaign_count = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->campaigns}");
        $approved_count = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->campaigns} WHERE approval='successful' AND campaign_status=1");
        $product_count = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->products}");
        $pending_reviews = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->products} WHERE review_status='pending'");

        echo '<div class="wrap"><h1>AffiliateHub – ACCESSTRADE</h1>';
        if (!empty($_GET['aah_notice'])) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['aah_notice']))) . '</p></div>';
        }
        echo '<p>Đồng bộ chiến dịch được duyệt, sản phẩm Datafeed và tạo bài review ở trạng thái chờ duyệt.</p>';
        echo '<div style="display:flex;gap:14px;flex-wrap:wrap;margin:16px 0">';
        $cards = array('Tổng chiến dịch'=>$campaign_count,'Chiến dịch được duyệt & đang chạy'=>$approved_count,'Sản phẩm đã nhập'=>$product_count,'Review chờ duyệt'=>$pending_reviews);
        foreach ($cards as $label=>$value) {
            echo '<div style="background:#fff;border:1px solid #ccd0d4;padding:16px 22px;min-width:160px"><strong style="font-size:24px">'.esc_html(number_format_i18n($value)).'</strong><br>'.esc_html($label).'</div>';
        }
        echo '</div>';

        echo '<h2>1. Cấu hình API</h2><form method="post" action="options.php">';
        settings_fields('aah_at_settings_group');
        echo '<table class="form-table"><tr><th>API Access Key</th><td><input type="password" autocomplete="new-password" name="'.$this->option.'[api_key]" value="'.esc_attr($s['api_key']).'" class="regular-text"><p class="description">Lấy API key trong hồ sơ Publisher ACCESSTRADE. Không chia sẻ key công khai.</p></td></tr>';
        echo '<tr><th>API Base URL</th><td><input name="'.$this->option.'[api_base]" value="'.esc_attr($s['api_base']).'" class="regular-text"></td></tr>';
        echo '<tr><th>UTM Source</th><td><input name="'.$this->option.'[utm_source]" value="'.esc_attr($s['utm_source']).'"></td></tr>';
        echo '<tr><th>UTM Medium</th><td><input name="'.$this->option.'[utm_medium]" value="'.esc_attr($s['utm_medium']).'"></td></tr>';
        echo '<tr><th>UTM Campaign</th><td><input name="'.$this->option.'[utm_campaign]" value="'.esc_attr($s['utm_campaign']).'"></td></tr>';
        echo '<tr><th>Tạo review khi đồng bộ</th><td><label><input type="checkbox" name="'.$this->option.'[auto_create_reviews]" value="1" '.checked($s['auto_create_reviews'],1,false).'> Tạo bài Pending Review cho sản phẩm mới</label></td></tr></table>';
        submit_button('Lưu cấu hình'); echo '</form>';

        echo '<hr><h2>2. Đồng bộ chiến dịch</h2><p>Chỉ lưu campaign có approval=successful. Campaign status=1 được dùng để lấy sản phẩm tự động.</p>';
        $this->action_form('aah_at_sync_campaigns', 'Đồng bộ chiến dịch đã duyệt');
        echo '<h2>3. Đồng bộ sản phẩm qua API Datafeed</h2><p>Datafeed API lọc theo <code>merchant</code> ở trường <code>campaign</code>; module lấy merchant từ campaign đã duyệt và đang chạy, sau đó phân trang tối đa 200 sản phẩm/trang.</p>';
        $this->action_form('aah_at_sync_products', 'Đồng bộ tất cả sản phẩm');
        echo '<h2>4. Import CSV Datafeed</h2><p>CSV phải có header tương ứng các trường ACCESSTRADE như product_id, name, desc, image, price, discount, cate, campaign, merchant, url, aff_link, sku.</p>';
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('aah_at_import_csv');
        echo '<input type="hidden" name="action" value="aah_at_import_csv"><input type="file" name="aah_at_csv" accept=".csv,text/csv" required> ';
        submit_button('Import CSV Datafeed','secondary','submit',false); echo '</form>';
        echo '<h2>5. Tạo bài review</h2><p>Tạo bài viết WordPress trạng thái Pending Review cho sản phẩm chưa có bài review. Nội dung sử dụng dữ liệu feed, không giả định đã trải nghiệm sản phẩm.</p>';
        $this->action_form('aah_at_create_reviews', 'Tạo review chờ duyệt');
        echo '<h2>6. Sản phẩm gần đây</h2>';
        $rows = $wpdb->get_results("SELECT id,product_name,merchant,original_price,discount_price,review_status,review_post_id FROM {$this->products} ORDER BY updated_at DESC LIMIT 20");
        echo '<table class="widefat striped"><thead><tr><th>Sản phẩm</th><th>Merchant</th><th>Giá</th><th>Giá KM</th><th>Review</th></tr></thead><tbody>';
        if ($rows) foreach ($rows as $r) {
            $review = esc_html($r->review_status);
            if ($r->review_post_id) { $review .= ' – <a href="'.esc_url(get_edit_post_link((int)$r->review_post_id)).'">Mở bài viết</a>'; }
            echo '<tr><td>'.esc_html(wp_trim_words($r->product_name,16)).'</td><td>'.esc_html($r->merchant).'</td><td>'.esc_html($this->money($r->original_price)).'</td><td>'.esc_html($this->money($r->discount_price)).'</td><td>'.$review.'</td></tr>';
        } else { echo '<tr><td colspan="5">Chưa có sản phẩm.</td></tr>'; }
        echo '</tbody></table>';

        echo '<h2>7. Nhật ký đồng bộ gần đây</h2>';
        $logs = $wpdb->get_results("SELECT * FROM {$this->logs} ORDER BY id DESC LIMIT 10");
        echo '<table class="widefat striped"><thead><tr><th>Thời gian</th><th>Job</th><th>Trạng thái</th><th>Thành công</th><th>Lỗi</th><th>Thông báo</th></tr></thead><tbody>';
        if ($logs) foreach ($logs as $l) echo '<tr><td>'.esc_html($l->created_at).'</td><td>'.esc_html($l->job_type).'</td><td>'.esc_html($l->status).'</td><td>'.(int)$l->items_success.'</td><td>'.(int)$l->items_failed.'</td><td>'.esc_html($l->message).'</td></tr>';
        else echo '<tr><td colspan="6">Chưa có log.</td></tr>';
        echo '</tbody></table></div>';
    }

    private function action_form($action, $label) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field($action);
        echo '<input type="hidden" name="action" value="'.esc_attr($action).'">';
        submit_button($label, 'primary', 'submit', false);
        echo '</form>';
    }

    private function api_request($method, $path, $params = array(), $body = null) {
        $s = $this->settings();
        if (empty($s['api_key'])) { return new WP_Error('aah_at_no_key', 'Chưa cấu hình API Access Key.'); }
        $url = trailingslashit($s['api_base']) . ltrim($path, '/');
        if (!empty($params)) { $url = add_query_arg($params, $url); }
        $args = array(
            'method' => strtoupper($method),
            'timeout' => 45,
            'redirection' => 3,
            'headers' => array(
                'Authorization' => 'Token ' . trim($s['api_key']),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            )
        );
        if ($body !== null) { $args['body'] = wp_json_encode($body); }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) { return $response; }
        $code = wp_remote_retrieve_response_code($response);
        $raw = wp_remote_retrieve_body($response);
        $json = json_decode($raw, true);
        if ($code < 200 || $code >= 300) {
            $message = is_array($json) && !empty($json['message']) ? $json['message'] : 'HTTP ' . $code . ': ' . substr(wp_strip_all_tags($raw), 0, 500);
            return new WP_Error('aah_at_http_error', $message, array('status'=>$code));
        }
        if (!is_array($json)) { return new WP_Error('aah_at_invalid_json', 'API trả về JSON không hợp lệ.'); }
        return $json;
    }

    public function handle_sync_campaigns() {
        $this->authorize_action('aah_at_sync_campaigns');
        $result = $this->sync_campaigns();
        $this->redirect_notice(is_wp_error($result) ? $result->get_error_message() : 'Đồng bộ chiến dịch hoàn tất: '.$result.' chiến dịch đã duyệt được lưu.');
    }

    private function sync_campaigns() {
        global $wpdb;
        $page = 1; $limit = 100; $saved = 0; $failed = 0; $total = null; $max_pages = 500;
        do {
            $json = $this->api_request('GET', '/v1/campaigns', array('approval'=>'successful','page'=>$page,'limit'=>$limit));
            if (is_wp_error($json)) { $this->log('campaigns','error',$json->get_error_message(),0,$saved,1); return $json; }
            $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : array();
            if ($total === null && isset($json['total'])) { $total = (int)$json['total']; }
            foreach ($data as $campaign) {
                if (!is_array($campaign) || empty($campaign['id'])) { $failed++; continue; }
                if (isset($campaign['approval']) && $campaign['approval'] !== 'successful') { continue; }
                $now = current_time('mysql');
                $description = $campaign['description'] ?? '';
                if (is_array($description)) { $description = wp_json_encode($description); }
                $row = array(
                    'campaign_id' => sanitize_text_field((string)$campaign['id']),
                    'campaign_name' => sanitize_text_field($campaign['name'] ?? ''),
                    'merchant' => sanitize_text_field($campaign['merchant'] ?? ''),
                    'approval' => sanitize_text_field($campaign['approval'] ?? ''),
                    'campaign_status' => isset($campaign['status']) ? (int)$campaign['status'] : 0,
                    'category' => sanitize_text_field($campaign['category'] ?? ''),
                    'sub_category' => sanitize_text_field($campaign['sub_category'] ?? ''),
                    'campaign_type' => sanitize_text_field((string)($campaign['type'] ?? '')),
                    'campaign_url' => esc_url_raw($campaign['url'] ?? ''),
                    'logo_url' => esc_url_raw($campaign['logo'] ?? ''),
                    'description' => wp_kses_post($description),
                    'start_time' => $this->mysql_datetime($campaign['start_time'] ?? ''),
                    'end_time' => $this->mysql_datetime($campaign['end_time'] ?? ''),
                    'raw_json' => wp_json_encode($campaign),
                    'last_synced_at' => $now,
                    'updated_at' => $now
                );
                $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->campaigns} WHERE campaign_id=%s", $row['campaign_id']));
                if ($exists) {
                    $ok = $wpdb->update($this->campaigns, $row, array('campaign_id'=>$row['campaign_id']));
                } else {
                    $row['created_at'] = $now;
                    $ok = $wpdb->insert($this->campaigns, $row);
                }
                if ($ok === false) { $failed++; } else { $saved++; }
            }
            $page++;
            if (count($data) < $limit) { break; }
        } while ($page <= $max_pages && ($total === null || (($page - 1) * $limit) < $total));
        $this->log('campaigns', $failed ? 'warning' : 'success', 'Campaigns API sync', $saved + $failed, $saved, $failed);
        return $saved;
    }

    public function handle_sync_products() {
        $this->authorize_action('aah_at_sync_products');
        $result = $this->sync_products();
        $this->redirect_notice(is_wp_error($result) ? $result->get_error_message() : 'Đồng bộ Datafeed hoàn tất: '.$result.' sản phẩm được cập nhật.');
    }

    private function sync_products() {
        global $wpdb;
        $campaigns = $wpdb->get_results("SELECT * FROM {$this->campaigns} WHERE approval='successful' AND campaign_status=1 AND merchant<>'' ORDER BY merchant");
        if (!$campaigns) { return new WP_Error('aah_at_no_campaigns', 'Chưa có chiến dịch được duyệt và đang chạy. Hãy đồng bộ chiến dịch trước.'); }
        $merchant_map = array();
        foreach ($campaigns as $c) {
            $key = strtolower(trim($c->merchant));
            if (!isset($merchant_map[$key])) { $merchant_map[$key] = $c; }
        }
        $total_saved = 0; $total_failed = 0;
        foreach ($merchant_map as $merchant => $campaign) {
            $page = 1; $limit = 200; $max_pages = 10000;
            do {
                // Tài liệu Datafeed ghi campaign là merchant (ví dụ lazada), không phải campaign_id.
                $json = $this->api_request('GET', '/v1/datafeeds', array('campaign'=>$merchant,'page'=>$page,'limit'=>$limit));
                if (is_wp_error($json)) { $total_failed++; $this->log('products','error',$merchant.': '.$json->get_error_message(),0,0,1); break; }
                $data = isset($json['data']) && is_array($json['data']) ? $json['data'] : array();
                $total = isset($json['total']) ? (int)$json['total'] : null;
                foreach ($data as $item) {
                    $ok = $this->upsert_product($item, $campaign);
                    if ($ok) { $total_saved++; } else { $total_failed++; }
                }
                $page++;
                if (count($data) < $limit) { break; }
            } while ($page <= $max_pages && ($total === null || (($page - 1) * $limit) < $total));
            // API feed theo merchant; không giả định mọi campaign đều có feed.
        }
        $this->log('products', $total_failed ? 'warning' : 'success', 'Datafeed API sync across approved active merchants', $total_saved + $total_failed, $total_saved, $total_failed);
        if ($this->settings()['auto_create_reviews']) { $this->create_pending_reviews(1000); }
        return $total_saved;
    }

    private function upsert_product($item, $campaign = null) {
        global $wpdb;
        if (!is_array($item)) { return false; }
        $external = sanitize_text_field((string)($item['product_id'] ?? $item['sku'] ?? ''));
        $name = sanitize_text_field($item['name'] ?? '');
        if ($external === '' || $name === '') { return false; }
        $merchant = sanitize_text_field($item['merchant'] ?? $item['campaign'] ?? ($campaign->merchant ?? ''));
        $campaign_id = $campaign ? $campaign->campaign_id : '';
        $campaign_name = $campaign ? $campaign->campaign_name : '';
        $now = current_time('mysql');
        $price = $this->numeric_price($item['price'] ?? null);
        $discount = $this->numeric_price($item['discount'] ?? null);
        $row = array(
            'source'=>'accesstrade',
            'external_product_id'=>$external,
            'merchant'=>$merchant,
            'campaign_id'=>$campaign_id,
            'campaign_name'=>$campaign_name,
            'product_name'=>$name,
            'product_description'=>wp_kses_post($item['desc'] ?? ''),
            'product_image'=>esc_url_raw($item['image'] ?? ''),
            'original_url'=>esc_url_raw($item['url'] ?? ''),
            'affiliate_url'=>esc_url_raw($item['aff_link'] ?? ''),
            'sku'=>sanitize_text_field($item['sku'] ?? ''),
            'category_name'=>sanitize_text_field($item['cate'] ?? ''),
            'original_price'=>$price,
            'discount_price'=>$discount,
            'discount_rate'=>$this->numeric_price($item['discount_rate'] ?? null),
            'status_discount'=>isset($item['status_discount']) ? (int)$item['status_discount'] : null,
            'source_updated_at'=>sanitize_text_field($item['update_time'] ?? ''),
            'raw_json'=>wp_json_encode($item),
            'last_synced_at'=>$now,
            'updated_at'=>$now
        );
        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->products} WHERE source='accesstrade' AND external_product_id=%s", $external));
        if ($exists) {
            // Không ghi đè post review đã tạo; chỉ cập nhật dữ liệu feed và link.
            $ok = $wpdb->update($this->products, $row, array('id'=>(int)$exists));
        } else {
            $row['created_at'] = $now;
            $row['review_status'] = 'not_created';
            $ok = $wpdb->insert($this->products, $row);
        }
        return $ok !== false;
    }

    public function handle_import_csv() {
        $this->authorize_action('aah_at_import_csv');
        if (empty($_FILES['aah_at_csv']['tmp_name']) || !is_uploaded_file($_FILES['aah_at_csv']['tmp_name'])) {
            $this->redirect_notice('Không nhận được file CSV hợp lệ.'); return;
        }
        $file = $_FILES['aah_at_csv'];
        if (!empty($file['size']) && $file['size'] > 50 * MB_IN_BYTES) { $this->redirect_notice('File vượt quá 50MB.'); return; }
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) { $this->redirect_notice('Không thể đọc file CSV.'); return; }
        $first = fgets($handle);
        if ($first === false) { fclose($handle); $this->redirect_notice('CSV rỗng.'); return; }
        $delimiter = (substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',';
        rewind($handle);
        $headers = fgetcsv($handle, 0, $delimiter);
        if (!$headers) { fclose($handle); $this->redirect_notice('CSV không có header.'); return; }
        $headers = array_map(function($v) { return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v))); }, $headers);
        $saved = 0; $failed = 0; $line = 1;
        while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if (count($values) !== count($headers)) { $failed++; continue; }
            $item = array_combine($headers, $values);
            if (!$item) { $failed++; continue; }
            // Một số file export dùng tên cột khác nhau.
            $item = $this->normalize_csv_row($item);
            if ($this->upsert_product($item, null)) { $saved++; } else { $failed++; }
        }
        fclose($handle);
        $this->log('csv_import', $failed ? 'warning' : 'success', 'CSV import: '.$file['name'], $saved + $failed, $saved, $failed);
        if ($this->settings()['auto_create_reviews']) { $this->create_pending_reviews(1000); }
        $this->redirect_notice('Import CSV xong. Thành công: '.$saved.', lỗi/bỏ qua: '.$failed.'.');
    }

    private function normalize_csv_row($row) {
        $aliases = array(
            'product_id'=>array('product_id','id','id_san_pham'),
            'name'=>array('name','product_name','ten_san_pham'),
            'desc'=>array('desc','description','product_description','mo_ta'),
            'image'=>array('image','image_url','product_image','anh'),
            'price'=>array('price','original_price','gia'),
            'discount'=>array('discount','discount_price','gia_khuyen_mai'),
            'cate'=>array('cate','category','category_name','danh_muc'),
            'campaign'=>array('campaign','merchant','advertiser'),
            'url'=>array('url','product_url','original_url'),
            'aff_link'=>array('aff_link','affiliate_url','tracking_link'),
            'sku'=>array('sku','product_sku'),
            'discount_rate'=>array('discount_rate'),
            'status_discount'=>array('status_discount'),
            'update_time'=>array('update_time')
        );
        $out = array();
        foreach ($aliases as $target=>$keys) {
            foreach ($keys as $key) { if (isset($row[$key])) { $out[$target] = $row[$key]; break; } }
        }
        return $out;
    }

    public function handle_create_reviews() {
        $this->authorize_action('aah_at_create_reviews');
        $count = $this->create_pending_reviews(1000);
        $this->redirect_notice('Đã tạo '.$count.' bài review ở trạng thái Pending Review.');
    }

    private function create_pending_reviews($limit = 1000) {
        global $wpdb;
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->products} WHERE review_post_id IS NULL OR review_post_id=0 ORDER BY id ASC LIMIT %d", $limit));
        $created = 0;
        foreach ($items as $p) {
            $title = 'Đánh giá ' . wp_strip_all_tags($p->product_name);
            $content = $this->build_review_content($p);
            $post_id = wp_insert_post(array(
                'post_type'=>'post',
                'post_status'=>'pending',
                'post_title'=>$title,
                'post_content'=>$content,
                'post_excerpt'=>wp_trim_words(wp_strip_all_tags($p->product_description), 35),
                'meta_input'=>array(
                    '_aah_at_product_id'=>(int)$p->id,
                    '_aah_at_external_product_id'=>$p->external_product_id,
                    '_aah_at_merchant'=>$p->merchant,
                    '_aah_at_affiliate_url'=>$p->affiliate_url,
                    '_aah_at_original_url'=>$p->original_url,
                    '_aah_at_price'=>$p->original_price,
                    '_aah_at_discount_price'=>$p->discount_price,
                    '_aah_at_image'=>$p->product_image
                )
            ), true);
            if (!is_wp_error($post_id) && $post_id) {
                $wpdb->update($this->products, array('review_post_id'=>(int)$post_id,'review_status'=>'pending','updated_at'=>current_time('mysql')), array('id'=>(int)$p->id));
                $created++;
            }
        }
        return $created;
    }

    private function build_review_content($p) {
        $parts = array();
        $parts[] = '<p><strong>Lưu ý:</strong> Bài viết này được tạo từ dữ liệu sản phẩm do nhà cung cấp/ACCESSTRADE cung cấp. Đây không phải đánh giá dựa trên trải nghiệm sử dụng thực tế.</p>';
        if ($p->product_image) { $parts[] = '<p><img src="'.esc_url($p->product_image).'" alt="'.esc_attr($p->product_name).'" loading="lazy" /></p>'; }
        if ($p->product_description) { $parts[] = '<h2>Thông tin sản phẩm</h2><p>'.wp_kses_post($p->product_description).'</p>'; }
        $parts[] = '<h2>Giá bán tham khảo</h2><ul>';
        if ($p->original_price !== null) { $parts[] = '<li>Giá niêm yết: '.esc_html($this->money($p->original_price)).'</li>'; }
        if ($p->discount_price !== null) { $parts[] = '<li>Giá khuyến mại theo dữ liệu nguồn: '.esc_html($this->money($p->discount_price)).'</li>'; }
        $parts[] = '</ul><p>Giá và tình trạng hàng có thể thay đổi. Vui lòng kiểm tra giá mới nhất tại trang nhà bán.</p>';
        if ($p->category_name) { $parts[] = '<h2>Danh mục</h2><p>'.esc_html($p->category_name).'</p>'; }
        $parts[] = '<h2>Thông tin mua hàng</h2>';
        if ($p->affiliate_url) {
            $parts[] = '<p><a href="'.esc_url($p->affiliate_url).'" rel="nofollow sponsored noopener" target="_blank">Kiểm tra giá và mua sản phẩm</a></p>';
        } else {
            $parts[] = '<p>Chưa có Affiliate Link trong dữ liệu nguồn. Vui lòng bổ sung link hợp lệ trước khi xuất bản.</p>';
        }
        $parts[] = '<p><small>Bài viết có thể chứa liên kết tiếp thị liên kết. Website có thể nhận hoa hồng khi bạn mua hàng qua liên kết này mà không làm tăng giá bạn phải trả.</small></p>';
        return implode("\n", $parts);
    }

    public function scheduled_sync() {
        $campaigns = $this->sync_campaigns();
        if (!is_wp_error($campaigns)) { $this->sync_products(); }
    }

    private function authorize_action($nonce_action) {
        if (!current_user_can('manage_options')) { wp_die('Bạn không có quyền thực hiện thao tác này.'); }
        check_admin_referer($nonce_action);
    }

    private function redirect_notice($message) {
        wp_safe_redirect(add_query_arg(array('page'=>'aah-accesstrade','aah_notice'=>rawurlencode($message)), admin_url('admin.php')));
        exit;
    }

    private function log($type, $status, $message, $total, $success, $failed) {
        global $wpdb;
        $wpdb->insert($this->logs, array(
            'job_type'=>sanitize_text_field($type),
            'status'=>sanitize_text_field($status),
            'message'=>sanitize_textarea_field($message),
            'items_total'=>(int)$total,
            'items_success'=>(int)$success,
            'items_failed'=>(int)$failed,
            'created_at'=>current_time('mysql')
        ));
    }

    private function numeric_price($value) {
        if ($value === null || $value === '') { return null; }
        if (is_numeric($value)) { return (float)$value; }
        $value = preg_replace('/[^0-9.\-]/', '', (string)$value);
        return $value === '' ? null : (float)$value;
    }

    private function money($value) {
        return ($value === null || $value === '') ? '—' : number_format_i18n((float)$value, 0) . ' ₫';
    }

    private function mysql_datetime($value) {
        if (!$value) { return null; }
        $ts = strtotime((string)$value);
        return $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
    }
}
