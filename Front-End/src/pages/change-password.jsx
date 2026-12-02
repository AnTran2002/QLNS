import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { KeyRound, LogOut } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Brand } from "@/components/app/brand";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api";
import { useAuth } from "@/hooks/use-auth";

/**
 * Màn hình bắt buộc khi tài khoản đang dùng mật khẩu tạm (cấp khi duyệt hợp đồng).
 * Backend chỉ cho phép API đổi mật khẩu và đăng xuất cho đến khi đổi xong.
 */
export default function ChangePasswordPage() {
  const { logout } = useAuth();
  const queryClient = useQueryClient();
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
      toast.success("Đã đổi mật khẩu. Chào mừng bạn đến hệ thống.");
      await queryClient.invalidateQueries({ queryKey: ["me"] });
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
            <KeyRound className="size-5" /> Đổi mật khẩu tạm
          </CardTitle>
          <CardDescription>
            Bạn đang dùng mật khẩu tạm do Nhân sự cấp. Hãy đặt mật khẩu mới (tối thiểu 8 ký tự, gồm chữ và số) để tiếp tục.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form className="flex flex-col gap-4" onSubmit={handleSubmit}>
            <div className="grid gap-2">
              <Label htmlFor="current-password">Mật khẩu tạm</Label>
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
          <button type="button" onClick={() => logout()} className="mt-4 flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground">
            <LogOut className="size-4" /> Đăng xuất
          </button>
        </CardContent>
      </Card>
    </div>
  );
}
