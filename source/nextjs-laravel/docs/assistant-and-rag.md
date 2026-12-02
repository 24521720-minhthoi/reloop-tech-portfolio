# Trợ lý ReLoop: AI, tra cứu và chuyển nhân viên

Mở `/help/assistant` hoặc nút **Trợ lý ReLoop** trên cửa hàng. Quản trị xem `/admin/assistant` để kiểm tra cấu hình, thống kê 30 ngày, phản hồi hữu ích và nguồn quy trình. Trạng thái đã cấu hình không có nghĩa key đã được kiểm chứng bằng yêu cầu thật.

## Cấu hình Gemini từ Google AI Studio

Tạo/copy key tại <https://aistudio.google.com/api-keys>. Chỉ điền trong `.env` backend, không gửi key lên chat, Git hoặc biến `NEXT_PUBLIC_*`:

```dotenv
RELOOP_AI_PROVIDER=gemini
RELOOP_AI_API_KEY=YOUR_GEMINI_KEY
RELOOP_AI_MODEL=gemini-3.5-flash-lite
RELOOP_AI_DAILY_CALLS=200
```

`gemini-3.5-flash-lite` là lựa chọn khởi đầu cho tác vụ RAG ngắn, ưu tiên độ trễ/chi phí; cần đánh giá tiếng Việt bằng câu hỏi thực tế. Khả năng sử dụng model và quota phụ thuộc project, kiểm tra AI Studio khi gặp lỗi. Không cam kết miễn phí không giới hạn. Key Gemini không dùng được với nhà cung cấp OpenAI. Nếu đã có `RELOOP_AI_MODEL=gpt-4.1-mini`, phải đổi model khi đổi provider.

Sau khi lưu `.env`:

```powershell
docker compose exec -T app php artisan config:clear
```

Hỏi một câu có nguồn, ví dụ “Phí giao hàng tiêu chuẩn là bao nhiêu?”. Câu trả lời có nhãn **ReLoop AI** mới xác nhận đã dùng mô hình cho câu đó; câu trả lời tra cứu vẫn có thể xuất hiện nếu mô hình hết quota, lỗi, thiếu nguồn hoặc trả kết quả không hợp lệ. Kiểm tra tổng lượt dùng AI ở quản trị. Backend dùng HTTPS `generateContent`, key trong header, JSON có schema; không đưa nội dung reasoning ra giao diện.

Google quy định nội dung gửi qua dịch vụ miễn phí có thể được dùng để cải thiện sản phẩm và được người đánh giá xem. Không đưa thông tin cá nhân, bí mật hoặc nội dung nhạy cảm vào câu hỏi. Mã hiện che email/số điện thoại phổ biến, **không bảo đảm nhận diện mọi dữ liệu cá nhân trong văn bản tự do**. Với dữ liệu khách thật, cần chọn chế độ dịch vụ và chính sách dữ liệu phù hợp trước khi vận hành.

## OpenAI hoặc mô hình local

OpenAI: chọn `RELOOP_AI_PROVIDER=openai`, `RELOOP_AI_MODEL=gpt-4.1-mini` và key riêng của OpenAI trong `RELOOP_AI_API_KEY`. Adapter gọi Responses API, `store:false`, JSON schema. `store:false` không đồng nghĩa mọi log phía nhà cung cấp đều được xóa ngay; xem chính sách dữ liệu của nhà cung cấp.

Ollama là lựa chọn tùy chọn, chưa tự tải model. Chạy rõ ràng:

```powershell
docker compose --profile local-ai up -d ollama
docker compose exec -T ollama ollama pull qwen3:1.7b
```

Đổi `.env`: `RELOOP_AI_PROVIDER=ollama`, `RELOOP_OLLAMA_URL=http://ollama:11434`, `RELOOP_OLLAMA_MODEL=qwen3:1.7b`, rồi `config:clear`. Model nhỏ tiết kiệm tài nguyên nhưng chất lượng/độ trễ phải đo trên máy đang chạy cả MySQL/PHP; không mặc định ngang chất lượng API. Docker profile giới hạn 3 GB, một lượt suy luận đồng thời.

## Gemini chính và Groq dự phòng

Cập nhật 29/10/2026: có adapter Groq Chat Completions và bộ chuyển dự phòng tuần tự. Cấu hình backend:

```dotenv
RELOOP_AI_PROVIDER=gemini
RELOOP_AI_MODEL=gemini-3.5-flash-lite
RELOOP_AI_API_KEY=YOUR_GEMINI_KEY
RELOOP_AI_FALLBACK_PROVIDER=groq
GROQ_API_KEY=YOUR_GROQ_KEY
RELOOP_GROQ_MODEL=openai/gpt-oss-120b
RELOOP_AI_TIMEOUT=8
RELOOP_AI_FALLBACK_TIMEOUT=10
RELOOP_AI_DAILY_CALLS=200
```

Key chỉ đặt trong `.env` đã được Git bỏ qua. `.env.example` luôn để trống key. Sau khi thay key/cấu hình, chạy `docker compose exec -T app php artisan config:clear`. Nếu key đã được gửi công khai hoặc trong hội thoại, thu hồi/thay key trong console của hãng và tự cập nhật `.env`.

Gemini được gọi trước. Khi lỗi kết nối, HTTP 429/5xx, cấu hình không dùng được, câu trả lời bị cắt hoặc không qua kiểm tra nguồn, thử Groq một lần với cùng nguồn và lịch sử đã che email/số điện thoại. Không gọi đồng thời cả hai khi Gemini đã trả lời hợp lệ, không tự gọi lại cùng hãng trong một yêu cầu. Groq dùng `openai/gpt-oss-120b` với JSON schema strict, không bật web/tool execution. Bộ kiểm tra nguồn, số liệu, HTML/URL và định dạng áp dụng giống nhau cho hai hãng. Từ chối an toàn rõ ràng của mô hình không được chuyển sang hãng khác để vượt qua từ chối.

Sau HTTP 429, tạm bỏ qua hãng theo `Retry-After` (5–3600 giây, mặc định 60). Lỗi mạng/5xx tạm nghỉ 30 giây; lỗi key 10 phút; lỗi cấu hình 5 phút. Lỗi định dạng lặp ba lần tạm nghỉ 60 giây. Hết thời gian nghỉ, câu hỏi tiếp theo thử lại hãng chính; thành công sẽ xóa trạng thái lỗi. Trạng thái phân biệt theo provider/model/fingerprint key; thay key không kế thừa thời gian nghỉ của key cũ. Cache mất hoặc khởi động lại có thể làm mất trạng thái tạm nghỉ, không làm mất hội thoại trong database.

Thời gian chờ cấu hình cho mỗi lượt gọi bị giới hạn tối đa 12 giây để nằm trong khóa gửi tin 35 giây. Cấu hình hiện tại là 8 giây cho chính + 10 giây cho dự phòng; chưa tính thời gian truy xuất DB và mạng giao diện. Trả lời tồn kho trực tiếp không cần gọi mô hình. Cả hai lỗi hoặc hết ngân sách nội bộ thì trở về tra cứu nguồn ReLoop, không làm hỏng phiên chat.

**200 lượt/ngày là tổng số lần gọi ra ngoài cho cả hai hãng**, gồm lần gọi lỗi và lần dự phòng, không phải 200 câu cho mỗi hãng. Giới hạn tài khoản hãng vẫn áp dụng riêng; không cộng thành một quota chung. Nếu chỉ còn một lượt nội bộ, gọi chính thất bại sẽ không được vượt trần để gọi thêm dự phòng.

`/admin/assistant` hiển thị thứ tự, model, cấu hình, kết quả gần nhất, thời gian nghỉ và số lượt gọi hôm nay. Đây là kết quả lần thử gần nhất, không phải kiểm tra kết nối liên tục. Mỗi câu trả lời AI lưu `ai_provider`, `ai_model`, `ai_fallback`, metadata thời gian/lý do thử; không lưu key, phản hồi lỗi thô hay reasoning. Gửi lại cùng client_key không tạo thêm câu trả lời và không gọi API thêm.

Nếu muốn Groq chính, đặt `RELOOP_AI_PROVIDER=groq`, `RELOOP_AI_FALLBACK_PROVIDER=gemini`, giữ `GROQ_API_KEY`, và điền **`GEMINI_API_KEY` riêng cùng `RELOOP_GEMINI_MODEL`** cho Gemini dự phòng. Không dùng key của hãng này để gọi hãng khác. Để tắt dự phòng, để trống `RELOOP_AI_FALLBACK_PROVIDER`.

## Dữ liệu và giới hạn hành vi

- RAG hiện là tìm kiếm từ khóa có trọng số: quy trình đã duyệt trong `config/assistant.php`, cấu hình phí giao hàng, bài lời khuyên **đã xuất bản**, và hồ sơ niêm yết đang bán. Chưa có embedding/vector database. Cập nhật bài/chính sách sẽ cập nhật nguồn lần truy xuất tiếp theo; AI không tự học từ hội thoại cũ.
- Sản phẩm/giá lấy trực tiếp từ server và lọc ngân sách, không để AI tạo sản phẩm. Nút nguồn mở đúng trang nội bộ; không crawl URL khách gửi.
- Cập nhật 28/10: lọc bắt buộc theo thương hiệu gắn với model trong database, loại thiết bị, model, dung lượng và khoảng giá. Câu hỏi chỉ có “Samsung” tìm mọi loại thiết bị Samsung; “điện thoại Samsung” không lấy máy tính bảng hoặc iPhone thay thế. Nhận diện hãng quen thuộc không có trong kho để báo chưa có hàng, thay vì nới bộ lọc. Câu hỏi về tồn kho trả trực tiếp từ database, không cần gọi AI.
- Câu hỏi tiếp nối “còn Samsung?”, “dưới 7 triệu”, “bản 256GB” sử dụng bộ lọc công khai gần nhất. Thay hãng thì bỏ model cũ; tìm kiếm mới không bị khóa vào sản phẩm đang mở. Kiểm thử có cả tên niêm yết không chứa hãng và trường hợp hãng/model không có hàng. Bộ hiểu câu hiện vẫn là quy tắc và alias, chưa bảo đảm mọi cách nói hoặc lỗi chính tả; cần tiếp tục thêm các câu hỏi thực tế vào bộ đánh giá.
- Kho quy trình có 28 mục được duyệt, cộng phí giao hàng/phương thức thanh toán từ cấu hình và bài đã xuất bản trong CMS. Bổ sung pin, linh kiện, cấu hình, phụ kiện, nhu cầu sử dụng, bảo hành chưa công bố, giỏ hàng, email, giao nhận, thu mua, đánh giá, ví/voucher và bản tin. Dữ liệu này được truy xuất khi hỏi, không phải huấn luyện lại Gemini. Không thêm thông tin sản phẩm hoặc chính sách chưa được xác nhận để tăng số lượng tài liệu.
- Khách chọn đơn/hồ sơ thuộc tài khoản mình để tra trạng thái. Kết quả đơn riêng và các lượt tra cứu riêng không gửi cho mô hình. Không trả địa chỉ/email nhận hàng trong câu trả lời tra cứu.
- AI không hủy đơn, sửa báo giá, xác nhận chuyển khoản, hoàn tiền, cộng ví hoặc cấp voucher. Giá sơ bộ vẫn do quy tắc định giá nội bộ, không phải LLM.
- Đầu ra bắt buộc đúng kiểu, nguồn nằm trong tập đã truy xuất; từ chối URL/HTML và số mới không có trong dữ liệu. Đây là lớp giảm sai lệch, chưa chứng minh mọi câu đều đúng. Cần kiểm tra hồ sơ và nguồn, lấy phản hồi thực tế để đánh giá.
- Lỗi kết nối, quota, output bị cắt hoặc không hợp lệ: thử hãng dự phòng nếu có cấu hình; nếu vẫn không có đáp án hợp lệ thì trích thông tin từ nguồn. Không retry cùng provider trong một yêu cầu. Giới hạn toàn hệ thống `RELOOP_AI_DAILY_CALLS` tính cả lần gọi lỗi và lần dự phòng; giới hạn tạo phiên/gửi tin áp dụng ở API. Đây là giới hạn lượt gọi, không phải hạn mức tiền từ nhà cung cấp.
- Nhấn **Nhắn nhân viên** yêu cầu đăng nhập, chuyển tối đa tám tin gần nhất (rút gọn) vào hộp thư tư vấn đang mở; thao tác lặp không tạo thêm bản chuyển. Hội thoại bot chuyển sang chỉ đọc. Nhân viên trả lời qua kênh tư vấn realtime hiện có.

## Lưu trữ và kiểm thử

Phiên khách có token bí mật, server chỉ lưu hash, hết hạn sau 24 giờ. Khi đăng nhập, khách chủ động nhận phiên cũ; tài khoản khác không được tự xem phiên. Phiên tài khoản hết hạn sau 30 ngày. Lịch sử chỉ lưu ở server, localStorage lưu mã phiên/token. Người dùng xóa phiên trong chat; hộp thư đã chuyển nhân viên có lịch sử riêng.

Lệnh `model:prune` cho model `AssistantThread` đã được đặt lịch hàng ngày. Phải chạy Laravel scheduler (`php artisan schedule:work` trong môi trường dev hoặc cron `schedule:run` trong production) để xóa vật lý; API chặn phiên hết hạn ngay cả khi scheduler chưa chạy.

```powershell
docker compose exec -T app php artisan test --filter=AssistantChatTest
npm run typecheck
npm run next:build
npm run test:assistant
```

Backend tests dùng HTTP giả lập, không tiêu API key. Kiểm thử trình duyệt dùng dữ liệu có nhãn riêng, tạo đơn COD và chuyển tư vấn rồi dọn dữ liệu; cần Docker, frontend production port 3000, Reverb và Chrome. Nếu cấu hình key thật, câu hỏi công khai trong browser smoke có thể gọi model; dùng môi trường không key khi cần kiểm thử hoàn toàn local.

## Nguồn tham khảo đã kiểm tra ngày 28/10/2026

- [Intercom Fin: nguồn kiến thức và hỗ trợ nhân viên](https://www.intercom.com/help/en/articles/7837535-fin-ai-agent-faqs).
- [OWASP: ngăn prompt injection và giới hạn quyền mô hình](https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html).
- [Google: API key phía backend](https://ai.google.dev/gemini-api/docs/api-key), [JSON có schema](https://ai.google.dev/gemini-api/docs/generate-content/structured-output), [model Flash-Lite](https://ai.google.dev/gemini-api/docs/models/gemini-3.5-flash-lite), [điều khoản dữ liệu](https://ai.google.dev/gemini-api/terms).
- [OpenAI: structured outputs](https://developers.openai.com/api/docs/guides/structured-outputs), [GPT-4.1 mini](https://developers.openai.com/api/docs/models/gpt-4.1-mini).
- [Ollama: Docker](https://docs.ollama.com/docker), [structured outputs](https://docs.ollama.com/capabilities/structured-outputs).
- [Groq: Chat Completions API](https://console.groq.com/docs/api-reference), [structured outputs và model hỗ trợ strict schema](https://console.groq.com/docs/structured-outputs), [rate limits và Retry-After](https://console.groq.com/docs/rate-limits). Đối chiếu Groq ngày 29/10/2026.
