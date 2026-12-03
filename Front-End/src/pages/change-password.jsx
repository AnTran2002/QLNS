import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, KeyRound, LogOut } from "lucide-react";
import { useNavigate } from "react-router";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Brand } from "@/components/app/brand";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api";
import { homeFor, useAuth } from "@/hooks/use-auth";

/**
 * Hai chế độ dùng chung màn hình:
 *  - Bắt buộc (mặc định): tài khoản đang dùng mật khẩu tạm do Nhân sự cấp. Chỉ được đổi mật khẩu hoặc đăng xuất.
 *  - Tự nguyện (voluntary): đổi mật khẩu của chính mình từ menu tài khoản. Có nút quay lại.
 * Backend kiểm tra mật khẩu hiện tại và chính sách mật khẩu ở cả hai chế độ.
 */
export default function ChangePasswordPage({ voluntary = false }) {
  const { logout, user } = useAuth();
  const queryClient = useQueryClient();
  const navigate = useNavigate();
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);

  async function handleSubmit(event) {
    event.preventDefault();
    setError("");
    if (next !== confirm) {
      setError("Mật khẩu xác nhận không khớp");
      return;
    }
    setSaving(true);
    try {
      await api.changePassword(current, next);
      await queryClient.invalidateQueries({ queryKey: ["me"] });
      if (voluntary) {
        toast.success("Đã đổi mật khẩu.");
        setCurrent("");
        setNext("");
        setConfirm("");
        navigate(homeFor(user), { replace: true });
      } else {
        toast.success("Đã đổi mật khẩu. Chào mừng bạn đến hệ thống.");
      }
    } catch (err) {
      setError(err.message || "Không đổi được mật khẩu");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="mx-auto flex min-h-svh max-w-md flex-col justify-center gap-6 px-4 py-10">
      <Brand />
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <KeyRound className="size-5" /> {voluntary ? "Đổi mật khẩu" : "Đổi mật khẩu tạm"}
          </CardTitle>
          <CardDescription>
            {voluntary
              ? "Nhập mật khẩu hiện tại rồi đặt mật khẩu mới (tối thiểu 8 ký tự, gồm chữ và số, khác mật khẩu cũ)."
              : "Bạn đang dùng mật khẩu tạm do Nhân sự cấp. Hãy đặt mật khẩu mới (tối thiểu 8 ký tự, gồm chữ và số) để tiếp tục."}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form className="flex flex-col gap-4" onSubmit={handleSubmit}>
            <div className="grid gap-2">
              <Label htmlFor="current-password">{voluntary ? "Mật khẩu hiện tại" : "Mật khẩu tạm"}</Label>
              <Input id="current-password" type="password" autoComplete="current-password" value={current} onChange={(e) => setCurrent(e.target.value)} required />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new-password">Mật khẩu mới</Label>
              <Input id="new-password" type="password" autoComplete="new-password" value={next} onChange={(e) => setNext(e.target.value)} required />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="confirm-password">Nhập lại mật khẩu mới</Label>
              <Input id="confirm-password" type="password" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} required />
            </div>
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
            <Button type="submit" disabled={saving}>
              {saving ? "Đang lưu…" : "Đổi mật khẩu"}
            </Button>
          </form>
          {voluntary ? (
            <button type="button" onClick={() => navigate(homeFor(user))} className="mt-4 flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground">
              <ArrowLeft className="size-4" /> Quay lại
            </button>
          ) : (
            <button type="button" onClick={() => logout()} className="mt-4 flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground">
              <LogOut className="size-4" /> Đăng xuất
            </button>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
