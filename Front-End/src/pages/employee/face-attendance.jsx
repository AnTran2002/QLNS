import { useEffect, useRef, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Camera, CameraOff, LogIn, LogOut, ScanFace, Wifi, WifiOff } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { ErrorState, LoadingState, PageHeader } from "@/components/app/kit";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { api } from "@/lib/api";
import { captureWithMotion, formatClock } from "@/lib/faceAttendance";

const STATUS_LABEL = { PRESENT: "Đúng giờ", LATE: "Đi muộn", REMOTE: "Làm từ xa", BUSINESS_TRIP: "Công tác", LEAVE: "Nghỉ phép", ABSENT: "Không tính công" };

/** Ngày theo giờ địa phương dạng YYYY-MM-DD (không dùng toISOString để tránh lệch múi giờ). */
function localKey(d) {
  return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, "0"), String(d.getDate()).padStart(2, "0")].join("-");
}

/** Các ngày làm việc từ hôm nay trở đi thuộc phiếu từ xa/công tác đã duyệt. */
export function upcomingRemoteDays(requests, todayKey) {
  const days = new Set();
  for (const r of requests) {
    if (r.status !== "APPROVED") continue;
    const d = new Date(`${String(r.start_date).slice(0, 10)}T00:00:00`);
    const last = new Date(`${String(r.end_date).slice(0, 10)}T00:00:00`);
    while (d <= last) {
      const key = localKey(d);
      const weekday = d.getDay() !== 0 && d.getDay() !== 6;
      if (weekday && key >= todayKey) days.add(key);
      d.setDate(d.getDate() + 1);
    }
  }
  return [...days].sort();
}

function formatDay(key) {
  return new Date(`${key}T00:00:00`).toLocaleDateString("vi-VN", { weekday: "long", day: "2-digit", month: "2-digit", year: "numeric" });
}

/** Khung camera dùng chung. Tắt camera khi rời trang để không giữ thiết bị. */
function CameraPreview({ videoRef, active }) {
  return (
    <div className="relative min-h-72 w-full flex-1 overflow-hidden rounded-lg border bg-muted">
      <video ref={videoRef} muted playsInline className="h-full w-full scale-x-[-1] object-cover" />
      {!active && (
        <div className="absolute inset-0 flex items-center justify-center text-sm text-muted-foreground">
          Camera đang tắt
        </div>
      )}
    </div>
  );
}

/**
 * Chấm công làm từ xa/công tác đã duyệt, không cần mạng văn phòng.
 * Chấm vào: bằng mã OTP gửi tới email. Có thể gửi mã trước cho một ngày làm việc sắp tới;
 * mã dùng được đến 09:30 của ngày đó, và nhập mã vào đúng ngày làm việc.
 * Chấm ra: không cần OTP.
 */
function OtpPunchCard({ today, checkinOpen, checkinDeadline, remoteDays }) {
  const queryClient = useQueryClient();
  const todayKey = localKey(new Date());
  const [picked, setPicked] = useState("");
  const [sent, setSent] = useState(null);
  const [code, setCode] = useState("");
  const selected = remoteDays.includes(picked) ? picked : remoteDays.includes(todayKey) ? todayKey : remoteDays[0];
  const isToday = selected === todayKey;
  const todayStatusOff = ["REMOTE", "BUSINESS_TRIP"].includes(today?.status);
  const checkedInToday = isToday && Boolean(today?.check_in);
  const checkedOutToday = isToday && Boolean(today?.check_out);
  const closedToday = isToday && !today?.check_in && !checkinOpen;

  const requestMutation = useMutation({
    mutationFn: (date) => api.otpRequest(date),
    onSuccess: (data) => {
      setSent(data);
      setCode("");
      toast.success(data.channel === "demo" ? "Đã tạo mã OTP (chế độ demo)" : `Đã gửi mã tới ${data.sent_to}`);
    },
    onError: (err) => toast.error(err.message),
  });

  const verifyMutation = useMutation({
    mutationFn: (value) => api.otpVerify({ code: value }),
    onSuccess: () => {
      toast.success("Đã chấm vào");
      setSent(null);
      setCode("");
      queryClient.invalidateQueries({ queryKey: ["face", "status"] });
    },
    onError: (err) => toast.error(err.message),
  });

  const checkoutMutation = useMutation({
    mutationFn: () => api.remoteCheckout(),
    onSuccess: () => {
      toast.success("Đã chấm ra");
      queryClient.invalidateQueries({ queryKey: ["face", "status"] });
    },
    onError: (err) => toast.error(err.message),
  });

  if (!selected) return null;
  const mySent = sent && sent.work_date === selected ? sent : null;

  return (
    <Card>
      <CardHeader>
        <CardTitle>Chấm công từ xa / công tác</CardTitle>
        <CardDescription>
          Phiếu làm từ xa hoặc công tác đã được HR duyệt. Chấm vào bằng mã OTP gửi tới email, không cần mạng văn phòng. Có thể gửi mã trước cho ngày làm việc sắp tới.
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="max-w-sm space-y-2">
          <label htmlFor="remote-day" className="text-sm font-medium">Ngày làm việc</label>
          <select
            id="remote-day"
            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
            value={selected}
            onChange={(e) => {
              setPicked(e.target.value);
              setSent(null);
              setCode("");
            }}
          >
            {remoteDays.map((d) => (
              <option key={d} value={d}>
                {formatDay(d)}{d === todayKey ? " (hôm nay)" : ""}
              </option>
            ))}
          </select>
        </div>

        {checkedOutToday ? (
          <p className="text-sm text-muted-foreground">Hôm nay bạn đã chấm vào và ra.</p>
        ) : checkedInToday ? (
          <div className="space-y-2">
            <p className="text-sm text-muted-foreground">Đã chấm vào lúc {formatClock(today.check_in)}. Chấm ra không cần OTP.</p>
            <Button variant="outline" disabled={checkoutMutation.isPending || !todayStatusOff} onClick={() => checkoutMutation.mutate()}>
              <LogOut className="mr-2 size-4" /> {checkoutMutation.isPending ? "Đang chấm…" : "Chấm ra"}
            </Button>
          </div>
        ) : closedToday ? (
          <p className="text-sm text-amber-600">Đã quá {checkinDeadline}, hôm nay không được tính công.</p>
        ) : (
          <>
            <Button disabled={requestMutation.isPending} onClick={() => requestMutation.mutate(selected)}>
              {requestMutation.isPending ? "Đang gửi…" : "Gửi mã chấm vào"}
            </Button>
            {mySent && (
              <div className="max-w-sm space-y-3">
                {mySent.demo_code && (
                  <p className="text-sm">
                    Mã demo: <span className="font-mono font-semibold">{mySent.demo_code}</span>{" "}
                    <span className="text-muted-foreground">(chỉ hiện khi trình diễn)</span>
                  </p>
                )}
                <p className="text-sm text-muted-foreground">
                  Đã gửi tới {mySent.sent_to}. Mã dùng để chấm vào ngày {formatDay(selected)}, hiệu lực đến {checkinDeadline} ngày đó.
                </p>
                {isToday ? (
                  <>
                    <Input
                      inputMode="numeric"
                      maxLength={6}
                      value={code}
                      onChange={(e) => setCode(e.target.value.replace(/\D/g, ""))}
                      placeholder="Nhập 6 chữ số"
                      aria-label="Mã OTP"
                    />
                    <Button disabled={code.length !== 6 || verifyMutation.isPending} onClick={() => verifyMutation.mutate(code)}>
                      {verifyMutation.isPending ? "Đang xác nhận…" : "Xác nhận"}
                    </Button>
                  </>
                ) : (
                  <p className="text-sm text-muted-foreground">Nhập mã này vào ngày làm việc đó, trước {checkinDeadline}.</p>
                )}
              </div>
            )}
          </>
        )}
      </CardContent>
    </Card>
  );
}

export default function FaceAttendancePage() {
  const queryClient = useQueryClient();
  const statusQuery = useQuery({ queryKey: ["face", "status"], queryFn: api.faceStatus });
  const remoteQuery = useQuery({ queryKey: ["remote", "mine"], queryFn: api.myWorkLocationRequests });
  const videoRef = useRef(null);
  const streamRef = useRef(null);
  const [cameraOn, setCameraOn] = useState(false);
  const [consent, setConsent] = useState(false);
  const [enrollPassword, setEnrollPassword] = useState("");
  const [captureInfo, setCaptureInfo] = useState(null);
  const [busy, setBusy] = useState("");

  function stopCamera() {
    streamRef.current?.getTracks().forEach((t) => t.stop());
    streamRef.current = null;
    if (videoRef.current) videoRef.current.srcObject = null;
    setCameraOn(false);
  }

  async function startCamera() {
    if (!navigator.mediaDevices?.getUserMedia) {
      toast.error("Trình duyệt không hỗ trợ camera. Hãy dùng Chrome hoặc Edge.");
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "user" }, audio: false });
      streamRef.current = stream;
      if (videoRef.current) {
        videoRef.current.srcObject = stream;
        await videoRef.current.play();
      }
      setCameraOn(true);
    } catch {
      toast.error("Không mở được camera. Hãy cấp quyền camera cho trang này.");
    }
  }

  useEffect(() => () => stopCamera(), []);

  const enrollMutation = useMutation({
    mutationFn: async () => {
      setBusy("enroll");
      setCaptureInfo(null);
      const descriptor = await captureWithMotion(videoRef.current, { onProgress: setCaptureInfo });
      return api.enrollFace({ descriptor, consent: true, currentPassword: s.face_enrolled ? enrollPassword : undefined });
    },
    onSuccess: () => {
      toast.success("Đã đăng ký khuôn mặt để chấm công");
      setEnrollPassword("");
      queryClient.invalidateQueries({ queryKey: ["face"] });
    },
    onError: (err) => toast.error(err.message),
    onSettled: () => setBusy(""),
  });

  const punchMutation = useMutation({
    mutationFn: async (type) => {
      setBusy(type);
      setCaptureInfo(null);
      const descriptor = await captureWithMotion(videoRef.current, { onProgress: setCaptureInfo });
      return api.punchFace({ type, descriptor });
    },
    onSuccess: (data, type) => {
      toast.success(type === "IN" ? (data?.status === "LATE" ? "Đã chấm vào (đi muộn)" : "Đã chấm vào") : "Đã chấm ra");
      queryClient.invalidateQueries({ queryKey: ["face", "status"] });
    },
    onError: (err) => toast.error(err.message),
    onSettled: () => setBusy(""),
  });

  if (statusQuery.isPending || remoteQuery.isPending) return <LoadingState />;
  if (statusQuery.isError) return <ErrorState error={statusQuery.error} onRetry={statusQuery.refetch} />;

  const s = statusQuery.data;
  const today = s.today;
  const canPunch = s.office_network && s.face_enrolled && cameraOn && !busy;
  const alreadyIn = Boolean(today?.check_in);
  const alreadyOut = Boolean(today?.check_out);
  const absent = today?.status === "ABSENT";
  const inClosed = !alreadyIn && (!s.checkin_open || absent);
  const offDay = ["REMOTE", "BUSINESS_TRIP"].includes(today?.status);
  const remoteDays = upcomingRemoteDays(remoteQuery.data ?? [], localKey(new Date()));

  return (
    <div className="space-y-6">
      <PageHeader
        eyebrow="Cá nhân"
        title="Chấm công khuôn mặt"
        description="Chấm vào và ra bằng khuôn mặt, chỉ khi bạn đang ở mạng văn phòng. Ảnh không được lưu, chỉ lưu đặc trưng số."
      />

      <div className="grid gap-4 md:grid-cols-3">
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Mạng hiện tại</CardDescription>
            <CardTitle className="flex items-center gap-2 text-base">
              {s.office_network ? <Wifi className="size-4" /> : <WifiOff className="size-4" />}
              {s.office_network ? "Mạng văn phòng" : "Ngoài văn phòng"}
            </CardTitle>
          </CardHeader>
          <CardContent className="text-sm text-muted-foreground">IP: {s.client_ip || "—"}</CardContent>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Khuôn mặt</CardDescription>
            <CardTitle className="flex items-center gap-2 text-base">
              <ScanFace className="size-4" />
              {s.face_enrolled ? "Đã đăng ký" : "Chưa đăng ký"}
            </CardTitle>
          </CardHeader>
        </Card>
        <Card>
          <CardHeader className="pb-2">
            <CardDescription>Hôm nay</CardDescription>
            <CardTitle className="text-base">
              {today ? `${formatClock(today.check_in)} → ${formatClock(today.check_out)}` : "Chưa chấm"}
            </CardTitle>
          </CardHeader>
          <CardContent>
            {today?.status && <Badge variant="secondary">{STATUS_LABEL[today.status] ?? today.status}</Badge>}
          </CardContent>
        </Card>
      </div>

      <div className="grid items-stretch gap-6 lg:grid-cols-2">
        <div className="flex h-full flex-col gap-6">
      {remoteDays.length > 0 && (
        <OtpPunchCard today={today} checkinOpen={s.checkin_open} checkinDeadline={s.checkin_deadline} remoteDays={remoteDays} />
      )}

      {s.face_enrolled && !offDay && (
        <Card>
          <CardHeader>
            <CardTitle>Chấm công</CardTitle>
            <CardDescription>
              {s.office_network
                ? `Mạng văn phòng: có thể chấm. Chỉ chấm vào đến ${s.checkin_deadline}; quá giờ, ngày đó không được tính công.`
                : "Bạn không ở mạng văn phòng nên chưa thể chấm. Làm từ xa hoặc công tác chấm bằng mã OTP ở phần trên."}
            </CardDescription>
          </CardHeader>
          {inClosed && !alreadyIn && (
            <CardContent className="text-sm text-amber-600">
              Đã quá {s.checkin_deadline}, hôm nay không được tính công. Đến giờ ra vẫn có thể chấm ra nếu đã chấm vào.
            </CardContent>
          )}
          <CardContent className="flex flex-wrap gap-2">
            <Button disabled={!canPunch || alreadyIn || inClosed} onClick={() => punchMutation.mutate("IN")}>
              <LogIn className="mr-2 size-4" />
              {busy === "IN" ? "Đang chấm…" : "Chấm vào"}
            </Button>
            <Button variant="outline" disabled={!canPunch || !alreadyIn || alreadyOut} onClick={() => punchMutation.mutate("OUT")}>
              <LogOut className="mr-2 size-4" />
              {busy === "OUT" ? "Đang chấm…" : "Chấm ra"}
            </Button>
          </CardContent>
        </Card>
      )}

      <Card className="flex-1">
        <CardHeader>
          <CardTitle>{s.face_enrolled ? "Đăng ký lại khuôn mặt" : "Đăng ký khuôn mặt"}</CardTitle>
          <CardDescription>
            Hệ thống chỉ lưu 128 số đặc trưng do trình duyệt tính ra, không lưu ảnh. Khi chụp, hãy đưa mặt lại gần hoặc ra xa camera, hoặc nghiêng đầu một chút, để xác nhận bạn đang có mặt trước camera.
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          <label className="flex items-start gap-2 text-sm">
            <input type="checkbox" className="mt-1" checked={consent} onChange={(e) => setConsent(e.target.checked)} />
            <span>Tôi đồng ý để công ty dùng đặc trưng khuôn mặt của tôi cho mục đích chấm công.</span>
          </label>
          {s.face_enrolled && (
            <div className="grid gap-2">
              <Label htmlFor="enroll-password">Mật khẩu hiện tại</Label>
              <Input
                id="enroll-password"
                type="password"
                autoComplete="current-password"
                value={enrollPassword}
                onChange={(e) => setEnrollPassword(e.target.value)}
                placeholder="Nhập để xác nhận đăng ký lại"
              />
            </div>
          )}
          <Button
            disabled={!cameraOn || !consent || busy !== "" || (s.face_enrolled && enrollPassword.length < 1)}
            onClick={() => enrollMutation.mutate()}
          >
            <ScanFace className="mr-2 size-4" />
            {busy === "enroll" ? "Đang đăng ký…" : s.face_enrolled ? "Đăng ký lại" : "Đăng ký khuôn mặt"}
          </Button>
        </CardContent>
      </Card>
        </div>

        <Card className="h-full">
          <CardHeader>
            <CardTitle>Camera</CardTitle>
            <CardDescription>Đứng trước camera, nhìn thẳng, đủ sáng.</CardDescription>
            {captureInfo && (
              <p className="text-xs tabular-nums text-muted-foreground" aria-live="polite">
                Khung có mặt: {captureInfo.faces} · Đổi kích thước: {captureInfo.scale === null ? "—" : `${Math.round((captureInfo.scale - 1) * 100)}%`} · Dịch ngang:{" "}
                {captureInfo.shift === null ? "—" : `${Math.round(captureInfo.shift * 100)}%`}
                {captureInfo.moved ? " · đã thấy chuyển động" : ""}
              </p>
            )}
          </CardHeader>
          <CardContent className="flex h-full flex-col gap-4">
            <div className="flex flex-1">
              <CameraPreview videoRef={videoRef} active={cameraOn} />
            </div>
            <div className="flex flex-wrap gap-2">
              {cameraOn ? (
                <Button variant="outline" onClick={stopCamera}>
                  <CameraOff className="mr-2 size-4" /> Tắt camera
                </Button>
              ) : (
                <Button variant="outline" onClick={startCamera}>
                  <Camera className="mr-2 size-4" /> Bật camera
                </Button>
              )}
            </div>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
