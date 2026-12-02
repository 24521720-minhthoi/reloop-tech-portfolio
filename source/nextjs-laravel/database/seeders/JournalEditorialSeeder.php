<?php
namespace Database\Seeders;
use App\Models\ExpertArticle;
use Illuminate\Database\Seeder;
class JournalEditorialSeeder extends Seeder {
    public function run():void {
        $this->call(ExpertAdviceSeeder::class);
        $extra=[
            ['slug'=>'chon-laptop-cu-cho-hoc-tap','title'=>'Chọn laptop cũ cho học tập: bắt đầu từ phần mềm cần dùng','category'=>'Hướng dẫn chọn laptop','summary'=>'Ngân sách, phần mềm học tập, màn hình và khả năng mang theo cần được cân nhắc cùng nhau.','body'=>"Bắt đầu bằng danh sách phần mềm bạn cần cho việc học hoặc công việc. Đối chiếu yêu cầu cấu hình do nhà phát triển phần mềm công bố với đúng model, RAM và bộ nhớ của máy định mua. Tên dòng máy không đủ để kết luận khả năng đáp ứng.\n\nĐọc hồ sơ màn hình, bàn phím, cổng kết nối, pin và bộ sạc của từng chiếc laptop. Hỏi nhân viên khi thông số chưa được ghi nhận; không suy ra pin còn tốt chỉ từ hình thức bên ngoài.\n\nĐặt cạnh nhau hai hoặc ba lựa chọn trong trang So sánh. Tính cả chi phí giao hàng và phụ kiện cần bổ sung. Nếu cần nâng cấp linh kiện, hãy hỏi khả năng tương thích và điều kiện bảo hành trước khi đặt."],
            ['slug'=>'chon-may-tinh-bang-cu','title'=>'Máy tính bảng cũ: kiểm tra phụ kiện trước khi chốt mua','category'=>'Máy tính bảng','summary'=>'Bút, bàn phím và bộ sạc có thể làm thay đổi đáng kể chi phí của một bộ máy.','body'=>"Hãy ghi rõ bạn cần đọc tài liệu, học trực tuyến, ghi chú hay vẽ. Kiểm tra đúng model và phiên bản bộ nhớ trước khi so sánh giá. Tên gọi tương tự không bảo đảm phụ kiện tương thích.\n\nBút, bàn phím và bộ sạc chỉ được coi là đi kèm khi được liệt kê trong mô tả của chiếc máy. Nếu thông tin chưa rõ, nhắn nhân viên xác nhận thay vì dựa vào ảnh minh họa.\n\nKhi nhận máy, đối chiếu tình trạng màn hình, cảm ứng, cổng sạc và mã thiết bị với hồ sơ. Lưu bằng chứng mở kiện và dùng mục hỗ trợ của đơn hàng nếu có sai lệch."],
            ['slug'=>'ho-so-kiem-dinh-reloop','title'=>'Bên trong ReLoop: một hồ sơ kiểm định cho từng chiếc máy','category'=>'Hồ sơ & kiểm định','summary'=>'Vì sao hai máy cùng model cần có hồ sơ riêng và những thông tin nào vẫn cần hỏi lại.','body'=>"Mỗi thiết bị đã qua sử dụng có tình trạng và lịch sử khác nhau. ReLoop gắn niêm yết với một phiên bản hồ sơ kiểm định để khách đọc thông tin của đúng chiếc máy trước khi đặt.\n\nHồ sơ hiển thị hạng ngoại hình, các hạng mục đã kiểm tra và ghi chú được công bố. Dữ liệu chưa ghi nhận được hiển thị là chưa có dữ liệu, không tự chuyển thành kết quả đạt.\n\nTrang so sánh giúp đặt các hồ sơ cạnh nhau để xem khác biệt về giá, dung lượng, phụ kiện và kết quả kiểm tra. Đây là công cụ hỗ trợ chọn máy, không tự chấm điểm hiệu năng hay quyết định thay khách. Nếu có điều chưa rõ, gửi câu hỏi cho nhân viên trước khi thanh toán."]
        ];
        foreach($extra as $row)ExpertArticle::firstOrCreate(['slug'=>$row['slug']],$row+['sources'=>[],'published'=>true]);
        $metadata=[
            'doc-ho-so-may-cu'=>['phones',['Kiểm định','Pin','Hồ sơ máy'],'journal-inspection.jpg',true],
            'kiem-tra-khoa-kich-hoat'=>['phones',['iPhone','Bảo mật'],'journal-phone.jpg',false],
            'chuan-bi-ban-may'=>['buy-sell',['Bán máy','Sao lưu','Bảo mật'],'journal-workspace.jpg',false],
            'chon-dien-thoai-theo-nhu-cau'=>['phones',['Ngân sách','So sánh'],'journal-phone.jpg',true],
            'gia-thu-mua-duoc-tinh-the-nao'=>['reloop',['Thu mua','Định giá'],'journal-inspection.jpg',false],
            'chon-laptop-cu-cho-hoc-tap'=>['computing',['Laptop','Học tập','Ngân sách'],'journal-workspace.jpg',true],
            'chon-may-tinh-bang-cu'=>['computing',['Máy tính bảng','Phụ kiện'],'tablet.jpg',false],
            'ho-so-kiem-dinh-reloop'=>['reloop',['Kiểm định','Hồ sơ máy','So sánh'],'workstation.jpg',false],
        ];
        foreach($metadata as $slug=>[$section,$tags,$image,$featured]){ $row=ExpertArticle::where('slug',$slug)->first();if($row&&!$row->cover_image)$row->update(['section'=>$section,'tags'=>$tags,'cover_image'=>'/images/'.(str_starts_with($image,'journal-')?'journal/':'editorial/').$image,'cover_alt'=>match($image){'journal-phone.jpg'=>'Điện thoại màu xanh trên bàn sáng — Sophia Stark / Unsplash','journal-inspection.jpg'=>'Điện thoại mở máy cùng bộ dụng cụ — Joel Rohland / Unsplash','journal-workspace.jpg'=>'Laptop, điện thoại và dụng cụ trên bàn — Bayu Syaits / Unsplash',default=>'Thiết bị công nghệ — ảnh minh họa chuyên mục'},'featured'=>$featured]); }
    }
}
