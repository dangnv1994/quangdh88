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
        add_action('admin_post_aah_at_add_woo_products', array($this, 'handle_add_woo_products'));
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
        echo '<h2>6. Lọc sản phẩm và thêm vào WooCommerce</h2>';
        if (!class_exists('WC_Product_External')) {
            echo '<div class="notice notice-warning inline"><p>WooCommerce chưa được kích hoạt hoặc chưa tải class sản phẩm affiliate.</p></div>';
        }
        $filters = $this->product_filter_values();
        $product_list = $this->query_filtered_products($filters);
        $merchants = $wpdb->get_col("SELECT DISTINCT merchant FROM {$this->products} WHERE merchant<>'' ORDER BY merchant");
        $categories = $wpdb->get_col("SELECT DISTINCT category_name FROM {$this->products} WHERE category_name<>'' ORDER BY category_name");
        $woo_map = $this->get_woo_product_map();

        echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'">';
        echo '<input type="hidden" name="page" value="aah-accesstrade">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="aah-product-keyword">Từ khóa</label></th><td><input id="aah-product-keyword" name="product_keyword" value="'.esc_attr($filters['keyword']).'" class="regular-text" placeholder="Tên, mô tả hoặc SKU"></td></tr>';
        echo '<tr><th><label for="aah-product-merchant">Merchant</label></th><td><select id="aah-product-merchant" name="product_merchant"><option value="">Tất cả merchant</option>';
        foreach ($merchants as $merchant) {
            echo '<option value="'.esc_attr($merchant).'" '.selected($filters['merchant'],$merchant,false).'>'.esc_html($merchant).'</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="aah-product-category">Danh mục</label></th><td><select id="aah-product-category" name="product_category"><option value="">Tất cả danh mục</option>';
        foreach ($categories as $category) {
            echo '<option value="'.esc_attr($category).'" '.selected($filters['category'],$category,false).'>'.esc_html($category).'</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th>Khoảng giá</th><td><input type="number" min="0" step="1000" name="product_min_price" value="'.esc_attr($filters['min_price']).'" placeholder="Giá tối thiểu"> – <input type="number" min="0" step="1000" name="product_max_price" value="'.esc_attr($filters['max_price']).'" placeholder="Giá tối đa"></td></tr>';
        echo '<tr><th><label for="aah-woo-status">Trạng thái WooCommerce</label></th><td><select id="aah-woo-status" name="product_woo_status">';
        foreach (array('all'=>'Tất cả','not_added'=>'Chưa thêm WooCommerce','added'=>'Đã thêm WooCommerce') as $value=>$label) {
            echo '<option value="'.esc_attr($value).'" '.selected($filters['woo_status'],$value,false).'>'.esc_html($label).'</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th><label for="aah-product-per-page">Số dòng/trang</label></th><td><select id="aah-product-per-page" name="product_per_page">';
        foreach (array(20,50,100) as $per_page) {
            echo '<option value="'.(int)$per_page.'" '.selected($filters['per_page'],$per_page,false).'>'.(int)$per_page.'</option>';
        }
        echo '</select></td></tr>';
        echo '</tbody></table>';
        submit_button('Lọc sản phẩm','secondary','submit',false);
        echo '</form>';

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('aah_at_add_woo_products');
        echo '<input type="hidden" name="action" value="aah_at_add_woo_products">';
        echo '<p><label for="aah-woo-product-status">Trạng thái sản phẩm tạo mới:</label> <select id="aah-woo-product-status" name="woo_product_status"><option value="draft">Draft - không hiển thị</option><option value="publish">Publish - hiển thị ngay</option></select> ';
        submit_button('Thêm sản phẩm đã chọn vào WooCommerce','primary','submit',false);
        echo '</p>';
        echo '<table class="widefat striped"><thead><tr><th><input type="checkbox" id="aah-select-all-products"></th><th>Sản phẩm</th><th>Merchant / Danh mục</th><th>Giá gốc</th><th>Giá KM</th><th>WooCommerce</th><th>Review</th></tr></thead><tbody>';
        if ($product_list['rows']) {
            foreach ($product_list['rows'] as $r) {
                $woo_id = isset($woo_map[$r->external_product_id]) ? (int)$woo_map[$r->external_product_id] : 0;
                $woo = $woo_id ? '<a href="'.esc_url(get_edit_post_link($woo_id)).'">Đã thêm – mở sản phẩm</a>' : 'Chưa thêm';
                $review = esc_html($r->review_status);
                if ($r->review_post_id) { $review .= ' – <a href="'.esc_url(get_edit_post_link((int)$r->review_post_id)).'">Mở bài viết</a>'; }
                echo '<tr><td>';
                if (!$woo_id) { echo '<input type="checkbox" name="product_ids[]" value="'.(int)$r->id.'">'; }
                echo '</td><td>'.esc_html(wp_trim_words($r->product_name,16)).'<br><small>'.esc_html($r->sku).'</small></td>';
                echo '<td>'.esc_html($r->merchant).'<br><small>'.esc_html($r->category_name).'</small></td>';
                echo '<td>'.esc_html($this->money($r->original_price)).'</td><td>'.esc_html($this->money($r->discount_price)).'</td>';
                echo '<td>'.$woo.'</td><td>'.$review.'</td></tr>';
            }
        } else {
            echo '<tr><td colspan="7">Không có sản phẩm phù hợp bộ lọc.</td></tr>';
        }
        echo '</tbody></table>';
        echo '</form>';
        echo '<script>document.getElementById("aah-select-all-products").addEventListener("change",function(){document.querySelectorAll(\'input[name="product_ids[]"]\').forEach(function(c){c.checked=this.checked;}.bind(this));});</script>';
        if ($product_list['total_pages'] > 1) {
            echo '<div class="tablenav"><div class="tablenav-pages">';
            for ($i=1;$i<=$product_list['total_pages'];$i++) {
                $args = array(
                    'page'=>'aah-accesstrade',
                    'product_keyword'=>$filters['keyword'],
                    'product_merchant'=>$filters['merchant'],
                    'product_category'=>$filters['category'],
                    'product_min_price'=>$filters['min_price'],
                    'product_max_price'=>$filters['max_price'],
                    'product_woo_status'=>$filters['woo_status'],
                    'product_per_page'=>$filters['per_page'],
                    'product_page'=>$i
                );
                $url = add_query_arg($args, admin_url('admin.php'));
                if ($i === $product_list['current_page']) {
                    echo '<strong>'.(int)$i.'</strong> ';
                } else {
                    echo '<a href="'.esc_url($url).'">'.(int)$i.'</a> ';
                }
            }
            echo '</div></div>';
        }

        echo '<h2>7. Nhật ký đồng bộ gần đây</h2>';
        $logs = $wpdb->get_results("SELECT * FROM {$this->logs} ORDER BY id DESC LIMIT 10");
        echo '<table class="widefat striped"><thead><tr><th>Thời gian</th><th>Job</th><th>Trạng thái</th><th>Thành công</th><th>Lỗi</th><th>Thông báo</th></tr></thead><tbody>';
        if ($logs) foreach ($logs as $l) echo '<tr><td>'.esc_html($l->created_at).'</td><td>'.esc_html($l->job_type).'</td><td>'.esc_html($l->status).'</td><td>'.(int)$l->items_success.'</td><td>'.(int)$l->items_failed.'</td><td>'.esc_html($l->message).'</td></tr>';
        else echo '<tr><td colspan="6">Chưa có log.</td></tr>';
        echo '</tbody></table></div>';
    }

    private function product_filter_values() {
        $per_page = isset($_GET['product_per_page']) ? (int)$_GET['product_per_page'] : 20;
        if (!in_array($per_page, array(20,50,100), true)) { $per_page = 20; }
        $woo_status = isset($_GET['product_woo_status']) ? sanitize_text_field(wp_unslash($_GET['product_woo_status'])) : 'all';
        if (!in_array($woo_status, array('all','not_added','added'), true)) { $woo_status = 'all'; }
        $min_price = isset($_GET['product_min_price']) ? sanitize_text_field(wp_unslash($_GET['product_min_price'])) : '';
        $max_price = isset($_GET['product_max_price']) ? sanitize_text_field(wp_unslash($_GET['product_max_price'])) : '';
        if ($min_price !== '' && !is_numeric($min_price)) { $min_price = ''; }
        if ($max_price !== '' && !is_numeric($max_price)) { $max_price = ''; }
        return array(
            'keyword'=>isset($_GET['product_keyword']) ? sanitize_text_field(wp_unslash($_GET['product_keyword'])) : '',
            'merchant'=>isset($_GET['product_merchant']) ? sanitize_text_field(wp_unslash($_GET['product_merchant'])) : '',
            'category'=>isset($_GET['product_category']) ? sanitize_text_field(wp_unslash($_GET['product_category'])) : '',
            'min_price'=>$min_price,
            'max_price'=>$max_price,
            'woo_status'=>$woo_status,
            'per_page'=>$per_page,
            'current_page'=>isset($_GET['product_page']) ? max(1,(int)$_GET['product_page']) : 1
        );
    }

    private function query_filtered_products($filters) {
        global $wpdb;
        $where = array('1=1');
        $args = array();
        if ($filters['keyword'] !== '') {
            $like = '%' . $wpdb->esc_like($filters['keyword']) . '%';
            $where[] = '(ap.product_name LIKE %s OR ap.product_description LIKE %s OR ap.sku LIKE %s)';
            $args[] = $like; $args[] = $like; $args[] = $like;
        }
        if ($filters['merchant'] !== '') {
            $where[] = 'ap.merchant=%s';
            $args[] = $filters['merchant'];
        }
        if ($filters['category'] !== '') {
            $where[] = 'ap.category_name=%s';
            $args[] = $filters['category'];
        }
        if ($filters['min_price'] !== '') {
            $where[] = 'COALESCE(ap.discount_price, ap.original_price)>=%f';
            $args[] = (float)$filters['min_price'];
        }
        if ($filters['max_price'] !== '') {
            $where[] = 'COALESCE(ap.discount_price, ap.original_price)<=%f';
            $args[] = (float)$filters['max_price'];
        }
        $woo_exists = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} wp ON wp.ID=pm.post_id WHERE pm.meta_key='_aah_at_external_product_id' AND pm.meta_value=ap.external_product_id AND wp.post_type='product' AND wp.post_status<> 'trash')";
        if ($filters['woo_status'] === 'added') {
            $where[] = $woo_exists;
        } elseif ($filters['woo_status'] === 'not_added') {
            $where[] = 'NOT ' . $woo_exists;
        }
        $where_sql = implode(' AND ', $where);
        $count_sql = "SELECT COUNT(*) FROM {$this->products} ap WHERE {$where_sql}";
        $total = (int)$wpdb->get_var($wpdb->prepare($count_sql, $args));
        $total_pages = (int)ceil($total / $filters['per_page']);
        $current_page = $total_pages ? min($filters['current_page'], $total_pages) : 1;
        $offset = ($current_page - 1) * $filters['per_page'];
        $row_sql = "SELECT ap.* FROM {$this->products} ap WHERE {$where_sql} ORDER BY ap.updated_at DESC LIMIT %d OFFSET %d";
        $row_args = array_merge($args, array($filters['per_page'], $offset));
        $rows = $wpdb->get_results($wpdb->prepare($row_sql, $row_args));
        return array('rows'=>$rows ?: array(), 'total'=>$total, 'total_pages'=>$total_pages, 'current_page'=>$current_page);
    }

    private function get_woo_product_map() {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT pm.meta_value AS external_id, MIN(wp.ID) AS woo_id
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} wp ON wp.ID=pm.post_id
             WHERE pm.meta_key='_aah_at_external_product_id'
               AND wp.post_type='product'
               AND wp.post_status<> 'trash'
             GROUP BY pm.meta_value"
        );
        $map = array();
        foreach ($rows as $row) { $map[(string)$row->external_id] = (int)$row->woo_id; }
        return $map;
    }

    public function handle_add_woo_products() {
        $this->authorize_action('aah_at_add_woo_products');
        if (!class_exists('WC_Product_External')) {
            $this->redirect_notice('WooCommerce chưa được kích hoạt hoặc không hỗ trợ sản phẩm affiliate.');
        }
        $ids = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? array_map('absint', wp_unslash($_POST['product_ids'])) : array();
        $ids = array_values(array_filter(array_unique($ids)));
        if (!$ids) { $this->redirect_notice('Chưa chọn sản phẩm để thêm vào WooCommerce.'); }
        $status = isset($_POST['woo_product_status']) && $_POST['woo_product_status'] === 'publish' ? 'publish' : 'draft';
        global $wpdb;
        $created = 0; $skipped = 0; $failed = 0;
        foreach ($ids as $id) {
            $p = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->products} WHERE id=%d", $id));
            if (!$p) { $failed++; continue; }
            if ($this->find_woo_product_id($p->external_product_id)) { $skipped++; continue; }
            $result = $this->create_woo_product($p, $status);
            if (is_wp_error($result)) {
                $failed++;
                error_log('[AAH] WooCommerce create failed for '.$p->external_product_id.': '.$result->get_error_message());
            } else {
                $created++;
            }
        }
        $this->log('woo_products', $failed ? 'warning' : 'success', 'Add selected products to WooCommerce', count($ids), $created, $failed);
        $message = 'Đã thêm '.$created.' sản phẩm vào WooCommerce.';
        if ($skipped) { $message .= ' Bỏ qua '.$skipped.' sản phẩm đã tồn tại.'; }
        if ($failed) { $message .= ' Lỗi '.$failed.' sản phẩm; xem wp-content/debug.log.'; }
        $this->redirect_notice($message);
    }

    private function find_woo_product_id($external_product_id) {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT wp.ID FROM {$wpdb->posts} wp
             INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=wp.ID
             WHERE pm.meta_key='_aah_at_external_product_id'
               AND pm.meta_value=%s
               AND wp.post_type='product'
               AND wp.post_status<> 'trash'
             LIMIT 1",
            (string)$external_product_id
        ));
    }

    private function create_woo_product($p, $status) {
        if (empty($p->affiliate_url)) {
            return new WP_Error('aah_at_missing_affiliate_url', 'Sản phẩm không có Affiliate URL.');
        }
        $product = new WC_Product_External();
        $product->set_name(wp_strip_all_tags($p->product_name));
        $product->set_status($status);
        $product->set_catalog_visibility('visible');
        $product->set_description(wp_kses_post($p->product_description));
        $product->set_short_description(wp_trim_words(wp_strip_all_tags($p->product_description), 55));
        $product->set_product_url(esc_url_raw($p->affiliate_url));
        $product->set_button_text('Mua ngay');
        if ($p->sku) { $product->set_sku(sanitize_text_field($p->sku)); }

        $regular = $p->original_price;
        $sale = $p->discount_price;
        if ($regular === null || $regular === '') {
            $regular = $sale;
            $sale = null;
        } elseif ($sale !== null && $sale !== '' && (float)$sale < (float)$regular) {
            $product->set_sale_price((string)$sale);
        } else {
            $sale = null;
        }
        if ($regular !== null && $regular !== '') { $product->set_regular_price((string)$regular); }

        $category_id = $this->ensure_woo_category($p->category_name);
        if ($category_id) { $product->set_category_ids(array($category_id)); }
        $product->update_meta_data('_aah_at_product_id', (int)$p->id);
        $product->update_meta_data('_aah_at_external_product_id', (string)$p->external_product_id);
        $product->update_meta_data('_aah_at_merchant', (string)$p->merchant);
        $product->update_meta_data('_aah_at_affiliate_url', (string)$p->affiliate_url);
        $product->update_meta_data('_aah_at_original_url', (string)$p->original_url);
        $product->update_meta_data('_aah_at_source', 'accesstrade');
        try {
            $product_id = $product->save();
        } catch (WC_Data_Exception $e) {
            return new WP_Error('aah_at_woo_save_error', $e->getMessage());
        }
        if (!$product_id) {
            return new WP_Error('aah_at_woo_save_error', 'WooCommerce không lưu được sản phẩm.');
        }
        if ($p->product_image) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $attachment_id = media_sideload_image(esc_url_raw($p->product_image), $product_id, wp_strip_all_tags($p->product_name), 'id');
            if (is_wp_error($attachment_id)) {
                error_log('[AAH] Image sideload failed for '.$p->external_product_id.': '.$attachment_id->get_error_message());
            } else {
                $product->set_image_id((int)$attachment_id);
                $product->save();
            }
        }
        return (int)$product_id;
    }

    private function ensure_woo_category($category_name) {
        $category_name = sanitize_text_field($category_name);
        if ($category_name === '') { return 0; }
        $term = term_exists($category_name, 'product_cat');
        if ($term) {
            return is_array($term) ? (int)$term['term_id'] : (int)$term;
        }
        $term = wp_insert_term($category_name, 'product_cat');
        if (is_wp_error($term)) {
            error_log('[AAH] Category create failed for '.$category_name.': '.$term->get_error_message());
            return 0;
        }
        return (int)$term['term_id'];
    }

    private function action_form($action, $label) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field($action);
        echo '<input type="hidden" name="action" value="'.esc_attr($action).'">';
        submit_button($label, 'primary', 'submit', false);
        echo '</form>';
    }

    
    private function api_request($method, $endpoint, $params = array()) {
        $settings = $this->settings();
        $access_key = $settings['api_key'];
        if (empty($access_key)) {
            return new WP_Error(
                'missing_access_key',
                'Chưa cấu hình ACCESSTRADE Access Key.'
            );
        }
        if (strpos($endpoint, '/campaigns') !== false) {
            $params = array_merge(
                array(
                    'page'     => 1,
                    'limit'    => 20,
                    'approval' => 'successful',
                ),
                $params
            );
        }       

        $api_base = rtrim($settings['api_base'], '/');
        $url = $api_base . '/' . ltrim($endpoint, '/');

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        $response = wp_remote_request($url, array(
            'method'  => strtoupper($method),
            'timeout' => 60,
            'headers' => array(
                'Authorization' => 'Token ' . trim($access_key),
                'Content-Type'  => 'Application/json',
                'Accept'        => 'application/json',
            ),
        ));
        error_log('[AAH] Request URL: ' . $url);

        if (is_wp_error($response)) {
            error_log('[AAH] API Error: ' . $response->get_error_message());
            return $response;
        }

        $http_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        error_log('[AAH] HTTP Code: ' . $http_code);
        error_log('[AAH] Response Body: ' . substr($body, 0, 3000));
        
        $data = json_decode($body, true);

        if ($http_code < 200 || $http_code >= 300) {
            return new WP_Error(
                'accesstrade_http_error',
                'ACCESSTRADE HTTP ' . $http_code . ': ' . substr($body, 0, 1000)
            );
        }

        if (json_last_error() !== JSON_ERROR_NONE) {
            return new WP_Error(
                'accesstrade_invalid_json',
                'JSON không hợp lệ: ' . json_last_error_msg()
                . '. Response: ' . substr($body, 0, 1000)
            );
        }

        if (is_string($data)) {
            $data = json_decode($data, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return new WP_Error(
                    'accesstrade_invalid_nested_json',
                    'JSON lồng không hợp lệ: ' . json_last_error_msg()
                    . '. Response: ' . substr($body, 0, 1000)
                );
            }
        }

        return $data;
    }


    public function handle_sync_campaigns() {
        $this->authorize_action('aah_at_sync_campaigns');
        $result = $this->sync_campaigns();
        $this->redirect_notice(is_wp_error($result) ? $result->get_error_message() : 'Đồng bộ chiến dịch hoàn tất: '.$result.' chiến dịch đã duyệt được lưu.');
    }

    private function sync_campaigns() {
        global $wpdb;
        $page = 1; $limit = 20; $saved = 0; $failed = 0; $total = null; $max_pages = 500;
        do {
            $json = $this->api_request('GET', '/v1/campaigns', array('approval'=>'successful','page'=>$page,'limit'=>$limit));
            if (is_wp_error($json)) { $this->log('campaigns','error',$json->get_error_message(),0,$saved,1); return $json; }
            $data = $this->extract_campaign_rows($json);
            if ($page === 1 && empty($data)) {
                $keys = is_array($json) ? implode(', ', array_keys($json)) : gettype($json);
                $error = new WP_Error('aah_at_empty_campaign_response', 'API không trả campaign hợp lệ. Top-level keys: ' . $keys);
                $this->log('campaigns','error',$error->get_error_message(),0,$saved,1);
                return $error;
            }
            if ($total === null && isset($json['total'])) { $total = (int)$json['total']; }
            foreach ($data as $campaign) {
                if (!is_array($campaign)) { $failed++; continue; }
                $campaign_id = $campaign['id'] ?? $campaign['campaign_id'] ?? '';
                if ($campaign_id === '') { $failed++; continue; }
                if (isset($campaign['approval']) && $campaign['approval'] !== 'successful') { continue; }
                $now = current_time('mysql');
                $description = $campaign['description'] ?? '';
                if (is_array($description)) { $description = wp_json_encode($description); }
                $row = array(
                    'campaign_id' => sanitize_text_field((string)$campaign_id),
                    'campaign_name' => sanitize_text_field($campaign['name'] ?? $campaign['campaign_name'] ?? ''),
                    'merchant' => sanitize_text_field($campaign['merchant'] ?? ''),
                    'approval' => sanitize_text_field($campaign['approval'] ?? ''),
                    'campaign_status' => isset($campaign['status']) ? (int)$campaign['status'] : (int)($campaign['campaign_status'] ?? 0),
                    'category' => sanitize_text_field($campaign['category'] ?? ''),
                    'sub_category' => sanitize_text_field($campaign['sub_category'] ?? ''),
                    'campaign_type' => sanitize_text_field((string)($campaign['type'] ?? '')),
                    'campaign_url' => esc_url_raw($campaign['url'] ?? $campaign['campaign_url'] ?? ''),
                    'logo_url' => esc_url_raw($campaign['logo'] ?? $campaign['logo_url'] ?? ''),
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

    private function extract_campaign_rows($json) {
        if (!is_array($json)) { return array(); }
        $containers = array($json);
        if (isset($json['data']) && is_array($json['data'])) {
            $containers[] = $json['data'];
        }
        foreach ($containers as $container) {
            foreach (array('campaigns', 'items', 'results', 'list', 'data') as $key) {
                if (isset($container[$key]) && $this->is_list($container[$key])) {
                    return array_values($container[$key]);
                }
            }
            if ($this->is_list($container)) {
                return array_values($container);
            }
        }
        return array();
    }

    private function is_list($value) {
        if (!is_array($value) || empty($value)) { return false; }
        $expected = 0;
        foreach ($value as $key => $unused) {
            if ($key !== $expected++) { return false; }
        }
        return true;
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
