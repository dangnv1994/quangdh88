# AffiliateHub – ACCESSTRADE Connector

Module WordPress bổ sung cho `ai-affiliate-hub`.

## Chức năng

- GET `/v1/campaigns?approval=successful&page=N&limit=100`
- Chỉ lưu chiến dịch `approval=successful`.
- Chỉ dùng campaign `status=1` và có `merchant` khi đồng bộ Datafeed.
- GET `/v1/datafeeds?campaign={merchant}&page=N&limit=200`
- Import CSV Datafeed qua màn hình quản trị.
- Upsert sản phẩm theo khóa `source + external_product_id`.
- Lọc sản phẩm theo từ khóa, merchant, danh mục, khoảng giá và trạng thái đã/chưa thêm WooCommerce.
- Tạo WooCommerce External Product từ các sản phẩm đã chọn; mặc định ở trạng thái Draft.
- Tự tạo danh mục WooCommerce theo `category_name` và tải ảnh feed làm ảnh đại diện.
- Giữ dữ liệu sản phẩm và Affiliate Link ACCESSTRADE riêng biệt.
- Tạo bài WordPress `post_status=pending` để biên tập viên duyệt.
- Cron đồng bộ mỗi 12 giờ.
- Nhật ký đồng bộ và thống kê.

## Cài đặt

1. Sao lưu database và mã nguồn WordPress.
2. Upload ZIP này tại **Plugins → Add New → Upload Plugin**.
3. Activate.
4. Vào menu **ACCESSTRADE**.
5. Nhập API Access Key. Header được gửi theo định dạng `Authorization: Token YOUR_KEY`.
6. Lưu cấu hình.
7. Chạy **Đồng bộ chiến dịch đã duyệt**.
8. Chạy **Đồng bộ tất cả sản phẩm**.
9. Dùng bộ lọc ở mục **Lọc sản phẩm và thêm vào WooCommerce**, chọn sản phẩm và bấm **Thêm sản phẩm đã chọn vào WooCommerce**.
10. Chạy **Tạo review chờ duyệt** (hoặc bật tự tạo khi đồng bộ).

## Datafeed API semantics

Tài liệu Publisher ACCESSTRADE mô tả `campaign` trong API `/v1/datafeeds` là merchant của owner sản phẩm (ví dụ `lazada`), không phải campaign ID. Module vì vậy gom merchant từ các campaign đã duyệt/đang chạy rồi truy vấn theo merchant.

API datafeeds giới hạn `limit` tối đa 200. Mỗi merchant được phân trang từ page=1.

Tài liệu:
- https://developers.accesstrade.vn/api-publisher-vietnamese/lay-danh-sach-campaigns
- https://developers.accesstrade.vn/api-publisher-vietnamese/lay-thong-tin-datafeeds
- https://developers.accesstrade.vn/api-publisher-vietnamese/authentication
- https://developers.accesstrade.vn/api-publisher-vietnamese/tao-tracking-link

## CSV

CSV cần có header. Tên cột chuẩn ACCESSTRADE được hỗ trợ:
`product_id,name,desc,image,price,discount,cate,campaign,merchant,url,aff_link,sku,discount_rate,status_discount,update_time`

Module nhận thêm alias phổ biến như `product_name`, `description`, `image_url`, `original_price`, `discount_price`, `category`, `affiliate_url`.

## Database

Module tạo 3 bảng độc lập:

- `wp_aah_at_campaigns`
- `wp_aah_at_products`
- `wp_aah_at_sync_logs`

Đây là lớp staging/integration riêng nhằm tránh đoán cấu trúc ba bảng AffiliateHub hiện hữu (`wp_aah_categories`, `wp_aah_products`, `wp_aah_product_links`). Sau khi kiểm tra `SHOW CREATE TABLE` của ba bảng hiện tại, cần viết adapter ánh xạ staging sang schema canonical. Không tự ý sửa các bảng hiện hữu khi chưa biết chính xác cột, unique key và quy tắc dữ liệu của chúng.

## Quan trọng trước production

- Kiểm tra quyền Datafeed cho từng merchant trên tài khoản Publisher.
- Một campaign đã duyệt không đảm bảo merchant có Datafeed hoặc có sản phẩm.
- Feed có thể trả `desc=null`, giá/ảnh/link có thể trống.
- Không tự tạo affiliate link bằng cách ghép URL. Chỉ dùng `aff_link` trả về hoặc API tạo link đúng campaign.
- Module hiện không gọi API tạo tracking link tự động; chỉ lưu `aff_link` từ Datafeed. Endpoint tạo tracking link cần xác nhận quyền và payload của tài khoản thực tế.
- CSV là cơ chế import dự phòng; cần tải feed từ nguồn ACCESSTRADE được cấp quyền.
- Review được tạo dưới dạng Pending Review, không tự publish.
- Bài viết mẫu không tuyên bố đã trải nghiệm sản phẩm.
- Kiểm tra chính sách bản quyền ảnh/mô tả và điều kiện sử dụng feed của từng advertiser.
- Thiết lập backup, giới hạn dung lượng upload và kiểm tra cron thực tế trên hosting.

## Lưu ý kỹ thuật

- Plugin yêu cầu PHP 7.4+ và WordPress 6.2+.
- Không lưu API key trong JavaScript hoặc HTML công khai.
- Khi API trả lỗi 401/403, kiểm tra API key/quyền truy cập.
- Với số lượng merchant lớn, nên chạy đồng bộ theo từng batch/merchant để tránh timeout. Bản đầu hiện chạy batch trong một request quản trị; cần chuyển sang Action Scheduler hoặc WP-Cron queue trước khi đồng bộ hàng trăm nghìn sản phẩm.
