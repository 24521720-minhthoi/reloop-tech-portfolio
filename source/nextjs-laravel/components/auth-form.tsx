"use client";

import Link from "next/link";
import { FormEvent, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { ArrowRight, Eye, EyeOff, ShieldCheck } from "lucide-react";
import { Brand } from "./brand";
import { login, register, safeReturnTo } from "@/lib/api-client";
import { isStaff, staffHome } from "@/lib/access";

export function AuthForm({ mode }: { mode: "login" | "register" }) {
  const isRegister = mode === "register";
  const router = useRouter();
  const pending = useRef(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [visible, setVisible] = useState(false);
  const [values, setValues] = useState({ full_name: "", email: "", phone: "", password: "", confirmation: "" });
  const field = (key: keyof typeof values) => ({ value: values[key], onChange: (event: React.ChangeEvent<HTMLInputElement>) => setValues(prev => ({ ...prev, [key]: event.target.value })) });

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending.current) return;
    setError("");
    if (isRegister && values.password !== values.confirmation) { setError("Mật khẩu xác nhận chưa khớp. Bạn kiểm tra lại nhé."); return; }
    pending.current = true; setLoading(true);
    try {
      const session = isRegister
        ? await register({ full_name: values.full_name.trim(), email: values.email.trim(), phone: values.phone.trim() || undefined, password: values.password, password_confirmation: values.confirmation })
        : await login(values.email.trim(), values.password);
      const next = safeReturnTo(new URLSearchParams(window.location.search).get("next"));
      const roles = session.user.roles;
      router.replace(isStaff(roles) ? ((roles.includes("ADMIN") && next.startsWith("/admin")) || next.startsWith("/operations/") ? next : staffHome(roles)) : next);
    } catch (error) { setError(error instanceof Error ? error.message : "Không thể hoàn tất. Vui lòng thử lại."); }
    finally { pending.current = false; setLoading(false); }
  }

  function switchMode(event: React.MouseEvent<HTMLAnchorElement>) {
    const next = new URLSearchParams(window.location.search).get("next");
    if (next) { event.preventDefault(); router.push(`${isRegister ? "/login" : "/register"}?next=${encodeURIComponent(safeReturnTo(next))}`); }
  }

  return <main className="auth-shell">
    <aside className="auth-story">
      <Brand />
      <div className="my-auto py-12">
        <p className="store-kicker">TÀI KHOẢN RELOOP</p>
        <h2 className="mt-4 text-3xl font-semibold leading-tight tracking-tight text-stone-900">Mua, bán và quản lý<br />thiết bị của bạn.</h2>
        <p className="mt-5 max-w-sm text-sm leading-7 text-stone-500">Theo dõi đơn hàng, xem báo giá kiểm định và quản lý yêu cầu trả hàng trong cùng một tài khoản.</p>
        <img className="auth-story-photo" src="/images/editorial/workstation.jpg" alt="Không gian làm việc với thiết bị công nghệ" width={1400} height={933} />
      </div>
      <p className="text-xs text-stone-500">ReLoop Tech · Thiết bị đã qua sử dụng</p>
    </aside>
    <section className="flex min-w-0 items-center justify-center bg-white px-6 py-10 sm:px-12">
      <div className="w-full max-w-md">
        <Link href="/" className="mb-8 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-emerald-700">← Về cửa hàng</Link>
        <p className="eyebrow text-emerald-700">{isRegister ? "BẮT ĐẦU CÙNG RELOOP" : "CHÀO MỪNG BẠN TRỞ LẠI"}</p>
        <h1 className="mt-3 text-3xl font-bold tracking-tight text-stone-900">{isRegister ? "Tạo tài khoản của bạn" : "Đăng nhập tài khoản"}</h1>
        <p className="mt-3 text-sm leading-6 text-slate-500">{isRegister ? "Tạo tài khoản để mua thiết bị, gửi yêu cầu thu mua và theo dõi đơn hàng." : "Đăng nhập bằng email và mật khẩu. Nhân viên sẽ được chuyển đến khu vận hành theo quyền được cấp."}</p>
        <form onSubmit={submit} className="mt-7 space-y-4">
          {isRegister && <label className="form-label" htmlFor="full_name">Họ và tên<input className="form-input" id="full_name" autoComplete="name" maxLength={255} required {...field("full_name")} /></label>}
          <label className="form-label" htmlFor="email">Email<input className="form-input" id="email" type="email" autoComplete="email" maxLength={255} required {...field("email")} /></label>
          {isRegister && <label className="form-label" htmlFor="phone">Số điện thoại <span className="font-normal text-slate-400">(không bắt buộc)</span><input className="form-input" id="phone" type="tel" autoComplete="tel" maxLength={30} {...field("phone")} /></label>}
          <label className="form-label" htmlFor="password">Mật khẩu<span className="relative block"><input className="form-input pr-12" id="password" type={visible ? "text" : "password"} autoComplete={isRegister ? "new-password" : "current-password"} minLength={isRegister ? 8 : 6} required {...field("password")} /><button type="button" className="absolute right-3 top-3 text-slate-400" aria-label={visible ? "Ẩn mật khẩu" : "Hiện mật khẩu"} onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></span>{isRegister && <span className="mt-1 block text-xs font-normal text-slate-400">Ít nhất 8 ký tự.</span>}</label>
          {isRegister && <label className="form-label" htmlFor="confirmation">Nhập lại mật khẩu<input className="form-input" id="confirmation" type="password" autoComplete="new-password" minLength={8} required {...field("confirmation")} /></label>}
          {error && <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{error}</p>}
          <button disabled={loading} className="btn-primary w-full justify-center">{loading ? "Đang xử lý…" : isRegister ? "Tạo tài khoản" : "Đăng nhập"}<ArrowRight size={17} /></button>
        </form>
        {!isRegister && <Link href="/forgot-password" className="mt-5 block text-right text-sm font-semibold text-emerald-700 hover:underline">Quên mật khẩu?</Link>}
        <p className="mt-6 text-center text-sm text-slate-500">{isRegister ? "Bạn đã có tài khoản?" : "Bạn chưa có tài khoản?"} <Link onClick={switchMode} href={isRegister ? "/login" : "/register"} className="font-bold text-emerald-700 hover:underline">{isRegister ? "Đăng nhập" : "Đăng ký ngay"}</Link></p>
        <p className="mt-8 flex items-center justify-center gap-2 border-t border-slate-100 pt-5 text-xs text-slate-400"><ShieldCheck size={15} />Thông tin tài khoản được sử dụng để xử lý giao dịch của bạn.</p>
      </div>
    </section>
  </main>;
}
