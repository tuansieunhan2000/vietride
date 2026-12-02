# VietRide · Kiểm tra SEO và hiệu năng ngày 01/12/2026

## Kết quả

Cả 39 trang cho thuê xe, hướng dẫn và lộ trình trên VietRide.vn vượt qua kiểm tra HTTP, canonical, chỉ thị lập chỉ mục, tiêu đề, mô tả, H1 và JSON-LD. Trang chủ công khai đạt 100/100 SEO và 100/100 Best Practices trong Lighthouse 13.4.1 trước khi triển khai R8. Sitemap Yoast được robots.txt công bố. [Sitemap VietRide](https://vietride.vn/sitemap_index.xml)

| Trang chủ Local | Báo cáo người dùng | Đo trước R8 bằng Chrome sạch | Đo R8 bằng Chrome sạch |
|---|---:|---:|---:|
| Performance mobile | 79 | 71 | 96 |
| LCP mobile | 4,3 giây | 4,2 giây | 2,7 giây |
| Performance desktop | 97 | 99 | 100 |
| LCP desktop | 1,3 giây | 0,8 giây | 0,6 giây |

Cột mobile của R8 là trung vị ba lượt chạy. Ba điểm Performance lần lượt là 95, 96 và 96, cả ba đều có CLS bằng 0. Các phép đo desktop và mốc trước R8 là từng lượt riêng. Báo cáo người dùng có tài nguyên của tiện ích Chrome và thanh quản trị WordPress. Bản local có noindex và chạy HTTP, tương ứng với SEO 69 và Best Practices 78.

R8 gom CSS dùng chung, tải sớm ảnh hero và font, thêm kích cỡ ảnh xe, sử dụng chuyển động của trình duyệt và sửa độ tương phản cho nhãn chuyên mục trên trang hướng dẫn. Trang chủ liên kết tới danh sách xe bằng một cụm từ sẵn có trong đoạn mở đầu và khai báo dịch vụ thuê xe trong JSON-LD. Nội dung chữ đã được đối chiếu trên 39 trang.

## Sau khi triển khai

1. **Kiểm tra bản đang phục vụ.** Mở trang chủ qua HTTPS trong phiên khách. Xác nhận có stylesheet `vietride-visitor.min.css` và ảnh hero trả về HTTP 200. Chạy lại Lighthouse từ cùng thiết bị và cấu hình mạng.
2. **Theo dõi tốc độ người dùng thật.** LCP mobile trong phòng đo còn 2,7 giây. Khi có đủ dữ liệu thực tế, xem LCP phân vị 75 trong Core Web Vitals của Search Console trước khi quyết định tối ưu máy chủ hay tiếp tục giảm dung lượng ảnh.
3. **Kiểm tra chỉ mục cho các trang nhận khách thuê.** Dùng URL Inspection cho trang chủ, danh sách xe và một trang xe cụ thể. Lần kiểm tra công khai xác nhận các điều kiện kỹ thuật cho phép lập chỉ mục. Trạng thái Google đã lập chỉ mục và hiệu quả tìm kiếm cần dữ liệu Search Console của chủ website.
