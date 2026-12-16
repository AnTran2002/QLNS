import { useMemo, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Download, Eye, FileCheck2, FileClock, FileText, FileUp, FileX2, KeyRound, Loader2, Pencil, ScanLine, Send, Upload, UserPlus, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/animate-ui/components/buttons/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/animate-ui/components/radix/dialog";
import { DOCUMENT_STATUS, DOCX_ACCEPT, ExtractedData, FilePicker, SCAN_ACCEPT, StatusBadge, ValidationReport } from "@/components/app/contract";
import { EmptyState, ErrorState, FormError, LoadingState, PageHeader, SearchField, Segmented, StatTile } from "@/components/app/kit";
import { Reveal, RevealGroup } from "@/components/app/motion";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Textarea } from "@/components/ui/textarea";
import { useMeta } from "@/hooks/use-meta";
import { api } from "@/lib/api";
import { formatDate, formatMoney } from "@/lib/format";
import { cn } from "@/lib/utils";

const FILTERS = ["PENDING_REVIEW", "APPROVED", "REJECTED", "ALL"];

const issueCount = (v) => (v ? (v.errors?.length ?? 0) + (v.missing?.length ?? 0) : 0);

function useTemplateDownload() {
  return useMutation({ mutationFn: api.downloadContractTemplate, onError: (err) => toast.error(err.message) });
}

/* ------------------------------------------------------------------ */
/* Tải hợp đồng mới                                                     */
/* ------------------------------------------------------------------ */

function UploadDialog({ open, onOpenChange, onUploaded, onDownloadTemplate, templatePending }) {
  const queryClient = useQueryClient();
  const { contractSchema } = useMeta();
  const [contract, setContract] = useState(null);
  const [scan, setScan] = useState(null);
  const [rejected, setRejected] = useState(null);

  const reset = () => {
    setContract(null);
    setScan(null);
    setRejected(null);
    upload.reset();
  };
  const upload = useMutation({
    mutationFn: () => api.uploadContractDocument({ contract, scan }),
    onSuccess: (doc) => {
      queryClient.invalidateQueries({ queryKey: ["contract-documents"] });
      toast.success(`Đã đọc hợp đồng của ${doc.full_name ?? "người lao động"} — kiểm tra rồi duyệt`);
      reset();
      onUploaded(doc.id);
    },
    onError: (err) => setRejected(err.details?.validation ? err.details : null),
  });

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        if (!o) reset();
        onOpenChange(o);
      }}
    >
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Tải lên hợp đồng lao động</DialogTitle>
          <DialogDescription>
            Hệ thống đọc file .docx (theo mẫu), lưu thông tin vào CSDL, cảnh báo ô thiếu và từ chối nội dung trái luật. Bản scan có chữ ký là bắt buộc trước khi
            duyệt tạo tài khoản.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-4">
          <FilePicker label="Hợp đồng (.docx)" hint="Điền theo mẫu của hệ thống — tối đa 5MB" accept={DOCX_ACCEPT} file={contract} onChange={setContract} required />
          <FilePicker label="Bản scan có chữ ký" hint="PDF/JPG/PNG — có thể bổ sung sau" accept={SCAN_ACCEPT} file={scan} onChange={setScan} />
          <FormError message={upload.error?.message} />
          {rejected && (
            <>
              <ValidationReport validation={rejected.validation} />
              <details className="rounded-xl border border-border/70 p-3">
                <summary className="cursor-pointer text-[13px] font-medium">Thông tin đã đọc được</summary>
                <ExtractedData data={rejected.extracted} schema={contractSchema} className="mt-3" />
              </details>
            </>
          )}
        </div>
        <DialogFooter className="sm:justify-between">
          <Button variant="ghost" onClick={onDownloadTemplate} disabled={templatePending}>
            {templatePending ? <Loader2 className="animate-spin" /> : <Download />} Tải mẫu hợp đồng
          </Button>
          <div className="flex gap-2">
          <Button variant="secondary" onClick={() => onOpenChange(false)}>
            Đóng
          </Button>
          <Button onClick={() => upload.mutate()} disabled={!contract || upload.isPending}>
            {upload.isPending ? <Loader2 className="animate-spin" /> : <Upload />} Đọc & kiểm tra
          </Button>
          </div>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/* ------------------------------------------------------------------ */
/* Chi tiết hồ sơ                                                       */
/* ------------------------------------------------------------------ */

/* Đối chiếu ảnh CCCD (OCR cục bộ) với hồ sơ. Ảnh không được lưu. */

const CCCD_STATUS = {
  match: ["Khớp", "bg-success/10 text-success"],
  mismatch: ["Lệch", "bg-destructive/10 text-destructive"],
  not_read: ["Không đọc được", "bg-warning/10 text-warning"],
  not_in_contract: ["Hợp đồng chưa có", "bg-muted text-muted-foreground"],
};

/** Cần HR xác nhận trước khi duyệt: có trường lệch, chưa đọc được, hoặc OCR báo độ tin cậy thấp. */
const cccdNeedsConfirm = (result) =>
  Boolean(result?.ocr?.needs_review || result?.comparison?.items?.some((i) => i.status === "mismatch" || i.status === "not_read"));

const IMAGE_ACCEPT = "image/jpeg,image/png,.jpg,.jpeg,.png";

/** Hai ô ảnh CCCD: mặt trước (số, họ tên, địa chỉ) và mặt sau (ngày cấp, nơi cấp, mã MRZ). Cần ít nhất một mặt. */
function CccdImagePickers({ front, back, onFront, onBack }) {
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <FilePicker label="Mặt trước (JPG/PNG)" hint="Số CCCD, họ tên, ngày sinh, địa chỉ" accept={IMAGE_ACCEPT} file={front} onChange={onFront} />
      <FilePicker label="Mặt sau (JPG/PNG)" hint="Ngày cấp, nơi cấp, mã MRZ" accept={IMAGE_ACCEPT} file={back} onChange={onBack} />
    </div>
  );
}

const CCCD_HELP =
  "Ảnh chỉ dùng để đọc trên máy chủ, không được lưu. Nên gửi cả hai mặt: mã MRZ ở mặt sau giúp xác nhận số CCCD, ngày sinh và chữ cái của họ tên. Vẫn đối chiếu với giấy tờ gốc trước khi lưu.";

function CccdCheckPanel({ docId, value, onChange }) {
  const [front, setFront] = useState(null);
  const [back, setBack] = useState(null);
  const check = useMutation({
    mutationFn: () => api.checkContractCccd({ cccd: front, cccdBack: back, id: docId }),
    onSuccess: (res) => onChange({ result: res, confirmed: false }),
  });
  const result = value.result;
  return (
    <section className="grid gap-3 rounded-xl border border-border/70 p-4">
      <div>
        <h3 className="text-[14px] font-semibold">Đối chiếu ảnh CCCD (tùy chọn)</h3>
        <p className="text-[12.5px] text-muted-foreground">{CCCD_HELP}</p>
      </div>
      <CccdImagePickers front={front} back={back} onFront={setFront} onBack={setBack} />
      <div>
        <Button size="sm" onClick={() => check.mutate()} disabled={(!front && !back) || check.isPending}>
          {check.isPending ? <Loader2 className="animate-spin" /> : <ScanLine />} {check.isPending ? "Đang đọc…" : "Đọc & đối chiếu"}
        </Button>
      </div>
      <FormError message={check.error?.message} />

      {result?.comparison && (
        <div className="grid gap-2">
          <p className="text-[13px]">
            Khớp <strong>{result.comparison.matched}/{result.comparison.compared}</strong> trường có đối chiếu.
            {result.ocr.needs_review && <span className="ml-2 text-warning">Có trường độ tin cậy thấp hoặc chưa đọc được — kiểm tra trên ảnh.</span>}
          </p>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Trường</TableHead>
                <TableHead>Hợp đồng</TableHead>
                <TableHead>Đọc từ ảnh</TableHead>
                <TableHead>Kết quả</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {result.comparison.items.map((item) => {
                const [label, cls] = CCCD_STATUS[item.status];
                return (
                  <TableRow key={item.field}>
                    <TableCell className="font-medium">{item.label}</TableCell>
                    <TableCell className="text-[13px]">{item.contract ?? "—"}</TableCell>
                    <TableCell className="text-[13px]">{item.ocr ?? "—"}</TableCell>
                    <TableCell>
                      <span className={cn("rounded-md px-2 py-0.5 text-[12px] font-medium", cls)}>{label}</span>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
          {cccdNeedsConfirm(result) && (
            <label className="flex items-start gap-2 text-[13px]">
              <input
                type="checkbox"
                className="mt-1"
                checked={value.confirmed}
                onChange={(e) => onChange({ ...value, confirmed: e.target.checked })}
              />
              <span>Tôi đã đối chiếu các trường lệch hoặc chưa đọc được với giấy tờ gốc và chịu trách nhiệm trước khi duyệt.</span>
            </label>
          )}
        </div>
      )}
    </section>
  );
}

/* ------------------------------------------------------------------ */
/* Thêm ứng viên: đọc CCCD (OCR) → điền thông tin → hợp đồng nháp để in  */
/* ------------------------------------------------------------------ */

/** Trường OCR của CCCD → trường của hợp đồng. */
const OCR_TO_FORM = {
  full_name: "full_name",
  id_number: "national_id",
  date_of_birth: "date_of_birth",
  gender: "gender",
  address: "address",
  issued_date: "national_id_issued_date",
  issued_place: "national_id_issued_place",
};
const YESNO_OPTIONS = ["Có", "Không"];

function enumOptions(key, schema) {
  switch (key) {
    case "gender":
      return schema.genders ?? [];
    case "contract_type":
      return Object.values(schema.contract_types ?? {});
    case "qualification":
      return Object.values(schema.qualifications ?? {});
    case "payment_method":
      return schema.payment_methods ?? [];
    default:
      return [];
  }
}

function CandidateField({ field, schema, value, onChange }) {
  const id = `cand-${field.key}`;
  const isChoice = field.type === "enum" || field.type === "yesno";
  const options = field.type === "yesno" ? YESNO_OPTIONS : enumOptions(field.key, schema);
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id} className="text-[13px]">
        {field.label}
        {field.required && <span className="text-destructive"> *</span>}
      </Label>
      {isChoice ? (
        <select id={id} value={value} onChange={(e) => onChange(e.target.value)} className="h-11 w-full rounded-xl border border-input bg-card px-3 text-[15px]">
          <option value="">— Chọn —</option>
          {options.map((o) => (
            <option key={o} value={o}>
              {o}
            </option>
          ))}
        </select>
      ) : (
        <Input id={id} value={value} onChange={(e) => onChange(e.target.value)} placeholder={field.hint} />
      )}
    </div>
  );
}

/**
 * target: { id: null } = thêm ứng viên mới; { id, raw } = sửa hồ sơ nháp GENERATED chưa có scan.
 * Được render có điều kiện ở trang, nên state khởi tạo lại mỗi lần mở.
 */
function CandidateDialog({ target, onClose, onSaved }) {
  const queryClient = useQueryClient();
  const { contractSchema: schema } = useMeta();
  const isEdit = Boolean(target?.id);
  const [values, setValues] = useState(() => ({ ...(target?.prefill ?? {}), ...(target?.raw ?? {}) }));
  const [cccdFront, setCccdFront] = useState(null);
  const [cccdBack, setCccdBack] = useState(null);
  const [ocrReview, setOcrReview] = useState(false);
  const [rejected, setRejected] = useState(null);

  const readCccd = useMutation({
    mutationFn: () => api.checkContractCccd({ cccd: cccdFront, cccdBack }),
    onSuccess: (res) => {
      const fields = res.ocr?.fields ?? {};
      setValues((prev) => {
        const next = { ...prev };
        for (const [from, to] of Object.entries(OCR_TO_FORM)) {
          if (fields[from]) next[to] = fields[from];
        }
        return next;
      });
      setOcrReview(Boolean(res.ocr?.needs_review));
      toast.success("Đã đọc CCCD — kiểm tra lại các ô được điền tự động");
    },
  });

  const save = useMutation({
    mutationFn: () => (isEdit ? api.updateContractDraft(target.id, values) : api.createContractDraft(values, target?.candidateId, target?.userId)),
    onSuccess: (doc) => {
      queryClient.invalidateQueries({ queryKey: ["contract-documents"] });
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      queryClient.invalidateQueries({ queryKey: ["contract-document", doc.id] });
      toast.success(isEdit ? "Đã cập nhật hợp đồng nháp" : `Đã tạo hợp đồng nháp cho ${doc.full_name ?? "ứng viên"}`);
      onSaved(doc.id);
    },
    onError: (err) => setRejected(err.details?.validation ? err.details : null),
  });

  const fields = schema?.fields ?? [];
  const sections = Object.entries(schema?.sections ?? {});
  const set = (key) => (v) => setValues((prev) => ({ ...prev, [key]: v }));

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>{isEdit ? "Sửa hợp đồng nháp" : "Tạo hợp đồng nháp"}</DialogTitle>
          <DialogDescription>
            {isEdit
              ? "Sửa được khi chưa có bản scan đã ký. Sau khi sửa, tải lại file mới để in."
              : "Đọc CCCD bằng OCR để điền sẵn thông tin, nhân sự bổ sung phần còn lại. Hệ thống tạo file hợp đồng để in và ký."}
          </DialogDescription>
        </DialogHeader>

        <div className="grid gap-5">
          {!isEdit && (
            <section className="grid gap-3 rounded-xl border border-border/70 p-4">
              <div>
                <h3 className="text-[14px] font-semibold">1. Đọc CCCD (tùy chọn)</h3>
                <p className="text-[12.5px] text-muted-foreground">{CCCD_HELP}</p>
              </div>
              <CccdImagePickers front={cccdFront} back={cccdBack} onFront={setCccdFront} onBack={setCccdBack} />
              <div>
                <Button size="sm" onClick={() => readCccd.mutate()} disabled={(!cccdFront && !cccdBack) || readCccd.isPending}>
                  {readCccd.isPending ? <Loader2 className="animate-spin" /> : <ScanLine />} {readCccd.isPending ? "Đang đọc…" : "Đọc CCCD"}
                </Button>
              </div>
              <FormError message={readCccd.error?.message} />
              {ocrReview && <p className="text-[13px] text-warning">Có trường độ tin cậy thấp hoặc chưa đọc được — kiểm tra lại trên ảnh gốc.</p>}
            </section>
          )}

          <section className="grid gap-4 rounded-xl border border-border/70 p-4">
            <h3 className="text-[14px] font-semibold">{isEdit ? "Thông tin hợp đồng" : "2. Thông tin hợp đồng"}</h3>
            {sections.map(([sectionKey, title]) => (
              <div key={sectionKey} className="grid gap-3">
                <h4 className="text-[13px] font-medium text-muted-foreground">{title}</h4>
                <div className="grid gap-3 sm:grid-cols-2">
                  {fields
                    .filter((f) => f.section === sectionKey)
                    .map((field) => (
                      <CandidateField key={field.key} field={field} schema={schema} value={values[field.key] ?? ""} onChange={set(field.key)} />
                    ))}
                </div>
              </div>
            ))}
          </section>

          <FormError message={save.error?.message} />
          {rejected && <ValidationReport validation={rejected.validation} />}
        </div>

        <DialogFooter>
          <Button variant="secondary" onClick={onClose}>
            Hủy
          </Button>
          <Button onClick={() => save.mutate()} disabled={save.isPending}>
            {save.isPending ? <Loader2 className="animate-spin" /> : <FileText />} {isEdit ? "Lưu thay đổi" : "Tạo hợp đồng nháp"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DocumentDialog({ id, onClose, onEdit }) {
  const queryClient = useQueryClient();
  const { contractSchema } = useMeta();
  const [scan, setScan] = useState(null);
  const [note, setNote] = useState("");
  const [mode, setMode] = useState(null); // "approve" | "reject"
  const [account, setAccount] = useState(null);
  const [cccd, setCccd] = useState({ result: null, confirmed: false });
  const { data: doc, isPending, error, refetch } = useQuery({
    queryKey: ["contract-document", id],
    queryFn: () => api.contractDocument(id),
    enabled: Boolean(id),
  });

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ["contract-documents"] });
    queryClient.invalidateQueries({ queryKey: ["candidates"] });
    queryClient.invalidateQueries({ queryKey: ["contract-document", id] });
  };
  const attach = useMutation({
    mutationFn: () => api.attachContractScan(id, scan),
    onSuccess: () => {
      setScan(null);
      refresh();
      toast.success("Đã cập nhật bản scan");
    },
  });
  const approve = useMutation({
    mutationFn: () => {
      // Ghi vết kết quả đối chiếu CCCD vào ghi chú duyệt (review_note) để còn lưu lại khi kiểm tra sau này.
      const summary = cccd.result?.comparison
        ? `Đối chiếu CCCD (ảnh): khớp ${cccd.result.comparison.matched}/${cccd.result.comparison.compared} trường`
        : "";
      return api.approveContractDocument(id, [summary, note.trim()].filter(Boolean).join(" · ") || undefined);
    },
    onSuccess: (res) => {
      refresh();
      ["employees", "contracts", "overview"].forEach((k) => queryClient.invalidateQueries({ queryKey: [k] }));
      setAccount(res.account);
      setMode(null);
      if (res.account) {
        toast.success(`Đã tạo tài khoản ${res.account.employee_code}`);
      } else {
        toast.success("Đã duyệt hợp đồng chính thức, nhân viên chuyển sang trạng thái chính thức");
      }
    },
    onError: () => refresh(),
  });
  const reject = useMutation({
    mutationFn: () => api.rejectContractDocument(id, note.trim()),
    onSuccess: () => {
      refresh();
      setMode(null);
      toast.success("Đã từ chối hồ sơ hợp đồng");
    },
  });
  const download = useMutation({ mutationFn: (kind) => api.downloadContractFile(id, kind), onError: (err) => toast.error(err.message) });

  const close = () => {
    setScan(null);
    setNote("");
    setMode(null);
    setAccount(null);
    setCccd({ result: null, confirmed: false });
    approve.reset();
    reject.reset();
    onClose();
  };
  const pending = doc?.status === "PENDING_REVIEW";
  const cccdBlocked = Boolean(cccd.result && cccdNeedsConfirm(cccd.result) && !cccd.confirmed);
  const actionError = (mode === "approve" ? approve.error : mode === "reject" ? reject.error : null)?.message;

  return (
    <Dialog open={Boolean(id)} onOpenChange={(o) => !o && close()}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle className="flex flex-wrap items-center gap-2">
            {doc ? (doc.full_name ?? "Hồ sơ hợp đồng") : "Hồ sơ hợp đồng"}
            {doc && <StatusBadge map={DOCUMENT_STATUS} status={doc.status} />}
          </DialogTitle>
          <DialogDescription>
            {doc
              ? `#${doc.id} · ${doc.contract_number ?? "chưa có số HĐ"} · tải lên bởi ${doc.uploader_name ?? "—"} · ${formatDate(doc.created_at)}`
              : "Đang tải…"}
          </DialogDescription>
        </DialogHeader>

        {error ? (
          <ErrorState error={error} onRetry={refetch} />
        ) : isPending ? (
          <LoadingState rows={2} />
        ) : (
          <div className="grid gap-5">
            {account && (
              <div className="rounded-xl border border-success/30 bg-success/8 p-4 text-[14px]">
                <p className="flex items-center gap-2 font-semibold text-success">
                  <KeyRound className="size-4" /> Đã tạo tài khoản nhân viên
                </p>
                <p className="mt-1 text-foreground/90">
                  Mã NV <strong className="font-mono">{account.employee_code}</strong> · {account.email} · mật khẩu tạm{" "}
                  <strong className="font-mono">{account.temporary_password}</strong> (chỉ hiển thị một lần). Nhân viên bắt buộc đổi mật khẩu ngay ở lần đăng nhập đầu.
                </p>
              </div>
            )}

            {doc.review_note && !pending && (
              <p className="text-[13px] text-muted-foreground">
                {doc.status === "APPROVED" ? "Duyệt" : "Từ chối"} bởi {doc.reviewer_name ?? "nhân sự"} ({formatDate(doc.reviewed_at)}): {doc.review_note}
              </p>
            )}
            {doc.status === "APPROVED" && doc.hired_employee_code && !account && (
              <p className="text-[13px] text-success">Đã tạo tài khoản {doc.hired_employee_code}.</p>
            )}

            <section className="grid gap-2">
              <h3 className="text-[14px] font-semibold">File hợp đồng</h3>
              <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={() => download.mutate("docx")} disabled={download.isPending}>
                  <FileText /> {doc.original_filename}
                </Button>
                {doc.has_scan ? (
                  <>
                    <Button size="sm" variant="outline" asChild>
                      <a href={api.contractFileUrl(doc.id, "scan")} target="_blank" rel="noreferrer">
                        <Eye /> Xem bản scan
                      </a>
                    </Button>
                    <Button size="sm" variant="ghost" onClick={() => download.mutate("scan")} disabled={download.isPending}>
                      <Download /> Tải scan
                    </Button>
                  </>
                ) : (
                  <span className="flex items-center gap-1.5 rounded-lg bg-warning/10 px-2.5 py-1.5 text-[12.5px] text-warning">
                    <ScanLine className="size-3.5" /> Chưa có bản scan — bắt buộc trước khi duyệt
                  </span>
                )}
              </div>
              {pending && doc.source === "GENERATED" && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-muted/50 p-3 text-[13px]">
                  <span className="text-muted-foreground">
                    Hợp đồng tạo từ hồ sơ ứng viên: tải file về, in ra, ký đủ hai bên, rồi tải bản scan lên để duyệt.
                  </span>
                  {!doc.has_scan && (
                    <Button size="sm" variant="outline" onClick={() => onEdit(doc)}>
                      <Pencil /> Sửa thông tin
                    </Button>
                  )}
                </div>
              )}
              {pending && (
                <div className="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                  <FilePicker
                    label={doc.has_scan ? "Thay bản scan" : "Bổ sung bản scan có chữ ký"}
                    hint="Nhân sự đối chiếu bản giấy rồi tải lên — PDF/JPG/PNG"
                    accept={SCAN_ACCEPT}
                    file={scan}
                    onChange={setScan}
                  />
                  <Button size="sm" onClick={() => attach.mutate()} disabled={!scan || attach.isPending} className="sm:mb-1">
                    {attach.isPending ? <Loader2 className="animate-spin" /> : <Upload />} Lưu scan
                  </Button>
                </div>
              )}
              <FormError message={attach.error?.message} />
            </section>

            <section className="grid gap-2">
              <h3 className="text-[14px] font-semibold">Kiểm tra pháp lý & đầy đủ</h3>
              <ValidationReport validation={approve.error?.details?.validation ?? doc.validation} />
              {doc.validation?.checked_at && <p className="text-[12px] text-muted-foreground">Kiểm tra lúc {doc.validation.checked_at}</p>}
            </section>

            <section className="grid gap-2">
              <h3 className="text-[14px] font-semibold">Thông tin trích xuất từ hợp đồng</h3>
              <ExtractedData data={doc.extracted} schema={contractSchema} />
            </section>

            {pending && <CccdCheckPanel docId={id} value={cccd} onChange={setCccd} />}

            {pending && (
              <section className="grid gap-3 rounded-xl border border-border/70 p-4">
                <Label htmlFor="doc-note">{mode === "reject" ? "Lý do từ chối (bắt buộc)" : "Ghi chú duyệt"}</Label>
                <Textarea id="doc-note" maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} placeholder={mode === "reject" ? "VD: Bản scan không khớp file mềm" : "Không bắt buộc"} />
                <FormError message={actionError} />
                <div className="flex flex-wrap justify-end gap-2">
                  <Button
                    variant="destructive"
                    disabled={reject.isPending}
                    onClick={() => (mode === "reject" ? note.trim().length >= 3 && reject.mutate() : setMode("reject"))}
                  >
                    {reject.isPending ? <Loader2 className="animate-spin" /> : <X />} {mode === "reject" ? "Xác nhận từ chối" : "Từ chối"}
                  </Button>
                  <Button
                    disabled={approve.isPending || !doc.has_scan || !doc.validation?.complete || cccdBlocked}
                    onClick={() => {
                      setMode("approve");
                      approve.mutate();
                    }}
                    title={
                      !doc.has_scan
                        ? "Cần bản scan"
                        : !doc.validation?.complete
                          ? "Hợp đồng còn thiếu hoặc sai thông tin"
                          : cccdBlocked
                            ? "Cần xác nhận kết quả đối chiếu CCCD"
                            : undefined
                    }
                  >
                    {approve.isPending ? <Loader2 className="animate-spin" /> : <Check />} Duyệt & tạo tài khoản
                  </Button>
                </div>
              </section>
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

/* ------------------------------------------------------------------ */
/* Ứng viên: phỏng vấn → thư thông báo → hợp đồng nháp → ký → tài khoản  */
/* ------------------------------------------------------------------ */

const CANDIDATE_LABEL = {
  INTERVIEWING: ["Đang phỏng vấn", "bg-muted text-muted-foreground"],
  PASSED: ["Đạt phỏng vấn", "bg-primary/10 text-primary"],
  OFFER_SENT: ["Đã gửi thư thông báo", "bg-primary/10 text-primary"],
  CONTRACT_DRAFTED: ["Đã tạo hợp đồng nháp", "bg-warning/10 text-warning"],
  SIGNED: ["Đã ký hợp đồng", "bg-success/10 text-success"],
  HIRED: ["Đã có tài khoản", "bg-success/10 text-success"],
  REJECTED: ["Không tiếp nhận", "bg-destructive/10 text-destructive"],
};

const CANDIDATE_FIELDS = [
  ["full_name", "Họ và tên *"],
  ["email", "Email"],
  ["phone", "Số điện thoại"],
  ["position", "Vị trí ứng tuyển"],
  ["department", "Phòng ban"],
  ["branch", "Chi nhánh (mã, VD: HN)"],
];

const SCREENING_LABEL = {
  MATCH: ["Đạt yêu cầu bắt buộc", "bg-success/10 text-success"],
  PARTIAL: ["Đạt một phần", "bg-warning/10 text-warning"],
  NO_MATCH: ["Thiếu yêu cầu bắt buộc", "bg-destructive/10 text-destructive"],
};

const CV_ACCEPT = ".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document";

function AddCandidateDialog({ open, onOpenChange }) {
  const queryClient = useQueryClient();
  const empty = { full_name: "", email: "", phone: "", position: "", department: "", branch: "" };
  const [form, setForm] = useState(empty);
  const [jobId, setJobId] = useState("");
  const [cv, setCv] = useState(null);
  const jobs = useQuery({ queryKey: ["job-postings"], queryFn: () => api.jobPostings(), enabled: open });
  const job = (jobs.data ?? []).find((j) => String(j.id) === jobId);
  const create = useMutation({
    mutationFn: () =>
      cv
        ? api.submitCandidateCv({ ...form, job_posting_id: jobId, cv })
        : api.createCandidate(form),
    onSuccess: (c) => {
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      if (c.screening) {
        toast.success(`Đã nhận CV — AI chấm ${c.screening.score}/100`);
      } else {
        toast.success("Đã thêm ứng viên");
      }
      setForm(empty);
      setCv(null);
      onOpenChange(false);
    },
  });
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Thêm ứng viên</DialogTitle>
          <DialogDescription>Ghi nhận ứng viên sau phỏng vấn. Khi đạt, chuyển trạng thái rồi tạo hợp đồng nháp từ danh sách.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 sm:grid-cols-2">
          {CANDIDATE_FIELDS.map(([key, label]) => (
            <div key={key} className={cn("grid gap-1.5", key === "full_name" && "sm:col-span-2")}>
              <Label htmlFor={`cand-new-${key}`} className="text-[13px]">
                {label}
              </Label>
              <Input id={`cand-new-${key}`} value={form[key]} onChange={(e) => setForm((f) => ({ ...f, [key]: e.target.value }))} />
            </div>
          ))}
        </div>
        <section className="grid gap-3 rounded-xl border border-border/70 p-4">
          <div>
            <h3 className="text-[14px] font-semibold">CV và vị trí ứng tuyển</h3>
            <p className="text-[12.5px] text-muted-foreground">
              Khi có CV, AI đọc và chấm theo yêu cầu bắt buộc của vị trí. Kết quả chỉ là gợi ý, HR quyết định mời phỏng vấn.
            </p>
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="cand-job" className="text-[13px]">
              Vị trí tuyển dụng
            </Label>
            <select id="cand-job" value={jobId} onChange={(e) => setJobId(e.target.value)} className="h-11 w-full rounded-xl border border-input bg-card px-3 text-[15px]">
              <option value="">— Không chọn (thêm thủ công) —</option>
              {(jobs.data ?? []).map((j) => (
                <option key={j.id} value={j.id}>
                  {j.title}
                </option>
              ))}
            </select>
          </div>
          {job && (
            <div className="grid gap-1 rounded-lg bg-muted/50 p-3 text-[12.5px]">
              <span className="font-medium">Yêu cầu bắt buộc:</span>
              <ul className="list-disc pl-5 text-muted-foreground">
                {job.must_have.map((r) => (
                  <li key={r}>{r}</li>
                ))}
              </ul>
            </div>
          )}
          <FilePicker label="CV (PDF hoặc DOCX)" hint="Tối đa 5MB, PDF phải có chữ (không phải ảnh scan)" accept={CV_ACCEPT} file={cv} onChange={setCv} />
        </section>
        <FormError message={create.error?.message} />
        <DialogFooter>
          <Button variant="secondary" onClick={() => onOpenChange(false)}>
            Hủy
          </Button>
          <Button onClick={() => create.mutate()} disabled={create.isPending || form.full_name.trim().length < 2 || (cv && !jobId)}>
            {create.isPending ? <Loader2 className="animate-spin" /> : <UserPlus />} Thêm ứng viên
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

const INBOUND_STATUS = {
  UNMATCHED: ["Chưa khớp vị trí", "bg-warning/10 text-warning"],
  NO_CV: ["Không có CV", "bg-muted text-muted-foreground"],
  ERROR: ["Lỗi đọc CV", "bg-destructive/10 text-destructive"],
};

/** Email ứng tuyển từ Gmail cần HR xử lý: gán vị trí cho email chưa khớp, hoặc xem lý do không xử lý được. */
function InboundPanel() {
  const queryClient = useQueryClient();
  const inbound = useQuery({ queryKey: ["inbound-emails"], queryFn: () => api.inboundEmails() });
  const jobs = useQuery({ queryKey: ["job-postings"], queryFn: () => api.jobPostings() });
  const [picked, setPicked] = useState({});
  const assign = useMutation({
    mutationFn: ({ id, jobId }) => api.assignInboundEmail(id, jobId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["inbound-emails"] });
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      toast.success("Đã gán vị trí và tạo ứng viên");
    },
    onError: (err) => toast.error(err.message),
  });
  const rows = inbound.data ?? [];
  if (inbound.isPending || rows.length === 0) return null;
  return (
    <section className="grid gap-3">
      <div className="flex items-center justify-between">
        <h2 className="text-[15px] font-semibold">Email ứng tuyển cần xử lý</h2>
        <span className="text-[12.5px] text-muted-foreground">{rows.length} email trong 30 ngày</span>
      </div>
      <div className="card overflow-hidden">
        <Table>
          <TableHeader>
            <TableRow className="hover:bg-transparent">
              <TableHead>Người gửi · tiêu đề</TableHead>
              <TableHead>Nhận lúc</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-right">Gán vị trí</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r) => {
              const [label, cls] = INBOUND_STATUS[r.status] ?? [r.status, "bg-muted"];
              return (
                <TableRow key={r.id}>
                  <TableCell>
                    <span className="grid">
                      <span className="text-[14px] font-medium">{r.from_email ?? "—"}</span>
                      <span className="text-[12.5px] text-muted-foreground">{r.subject ?? "(không có tiêu đề)"}</span>
                    </span>
                  </TableCell>
                  <TableCell className="text-[13px] text-muted-foreground">{formatDate(r.received_at)}</TableCell>
                  <TableCell>
                    <span className={cn("rounded-md px-2 py-0.5 text-[12px] font-medium", cls)}>{label}</span>
                    {r.error && <span className="mt-1 block text-[12px] text-muted-foreground">{r.error}</span>}
                  </TableCell>
                  <TableCell>
                    {r.status === "UNMATCHED" && r.has_cv ? (
                      <div className="flex flex-wrap justify-end gap-1.5">
                        <select
                          aria-label="Chọn vị trí"
                          value={picked[r.id] ?? ""}
                          onChange={(e) => setPicked((p) => ({ ...p, [r.id]: e.target.value }))}
                          className="h-9 rounded-md border border-input bg-card px-2 text-[13px]"
                        >
                          <option value="">— Chọn vị trí —</option>
                          {(jobs.data ?? []).map((j) => (
                            <option key={j.id} value={j.id}>
                              {j.title}
                            </option>
                          ))}
                        </select>
                        <Button size="sm" disabled={!picked[r.id] || assign.isPending} onClick={() => assign.mutate({ id: r.id, jobId: picked[r.id] })}>
                          <Check /> Tạo ứng viên
                        </Button>
                      </div>
                    ) : (
                      <span className="text-[12.5px] text-muted-foreground">Cần xử lý thủ công</span>
                    )}
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      </div>
    </section>
  );
}

function ScreeningDetailDialog({ candidate, onClose }) {
  const s = candidate.screening;
  const detail = s.detail ?? {};
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[92svh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>
            {candidate.full_name} · {s.score}/100
          </DialogTitle>
          <DialogDescription>
            {candidate.job_title ?? "Chưa gắn vị trí"} · AI ({detail.model ?? "—"}) chấm lúc {formatDate(s.screened_at)}. Kết quả chỉ là gợi ý.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-4 text-[14px]">
          <section className="grid gap-2">
            <h3 className="font-semibold">Yêu cầu bắt buộc</h3>
            <ul className="grid gap-2">
              {(detail.must_have ?? []).map((m) => (
                <li key={m.requirement} className="rounded-lg border border-border/70 p-3">
                  <span className={cn("font-medium", m.met ? "text-success" : "text-destructive")}>{m.met ? "Đạt" : "Chưa đạt"}</span> — {m.requirement}
                  {m.evidence && <span className="mt-1 block text-[12.5px] text-muted-foreground">Trong CV: “{m.evidence}”</span>}
                </li>
              ))}
            </ul>
          </section>
          {(detail.nice_to_have_matched ?? []).length > 0 && (
            <section className="grid gap-1">
              <h3 className="font-semibold">Yêu cầu nên có đã đạt</h3>
              <ul className="list-disc pl-5">
                {detail.nice_to_have_matched.map((t) => (
                  <li key={t}>{t}</li>
                ))}
              </ul>
            </section>
          )}
          {(detail.strengths ?? []).length > 0 && (
            <section className="grid gap-1">
              <h3 className="font-semibold">Điểm mạnh</h3>
              <ul className="list-disc pl-5">
                {detail.strengths.map((t) => (
                  <li key={t}>{t}</li>
                ))}
              </ul>
            </section>
          )}
          {(detail.concerns ?? []).length > 0 && (
            <section className="grid gap-1">
              <h3 className="font-semibold">Cần lưu ý</h3>
              <ul className="list-disc pl-5">
                {detail.concerns.map((t) => (
                  <li key={t}>{t}</li>
                ))}
              </ul>
            </section>
          )}
        </div>
        <DialogFooter>
          <Button variant="secondary" onClick={onClose}>
            Đóng
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function InviteDialog({ candidate, onOpenChange }) {
  const queryClient = useQueryClient();
  const [time, setTime] = useState("");
  const [location, setLocation] = useState("");
  const invite = useMutation({
    mutationFn: () => api.inviteCandidate(candidate.id, time.trim(), location.trim()),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      toast.success(`Đã gửi thư mời tới ${candidate.email}`);
      onOpenChange(false);
    },
    onError: (err) => toast.error(err.message),
  });

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Gửi thư mời phỏng vấn</DialogTitle>
          <DialogDescription>
            Thư thông báo CV đạt vòng sàng lọc và mời phỏng vấn sẽ được gửi thật tới <strong>{candidate.email}</strong> từ hộp thư tuyển dụng. Bấm gửi nghĩa là HR xác nhận gửi thư này.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="grid gap-1.5">
            <Label htmlFor="invite-time">Thời gian phỏng vấn *</Label>
            <Input id="invite-time" value={time} onChange={(e) => setTime(e.target.value)} placeholder="Ví dụ: 9:00, thứ Hai 15/12/2026" />
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="invite-location">Địa điểm / hình thức *</Label>
            <Input id="invite-location" value={location} onChange={(e) => setLocation(e.target.value)} placeholder="Ví dụ: Phòng họp tầng 3 hoặc Google Meet" />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={invite.isPending}>
            Hủy
          </Button>
          <Button onClick={() => invite.mutate()} disabled={invite.isPending || !time.trim() || !location.trim()}>
            {invite.isPending ? <Loader2 className="animate-spin" /> : null} Gửi thư mời
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function DecisionDialog({ candidate, status, onOpenChange }) {
  const queryClient = useQueryClient();
  const passing = status === "PASSED";
  const [nextStep, setNextStep] = useState("");
  const decide = useMutation({
    mutationFn: () => api.setCandidateStatus(candidate.id, status, null, { next_step: passing ? nextStep.trim() : null }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      toast.success(passing ? `Đã gửi thư báo đạt tới ${candidate.email}` : `Đã gửi thư cảm ơn tới ${candidate.email}`);
      onOpenChange(false);
    },
    onError: (err) => toast.error(err.message),
  });

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{passing ? "Thông báo đạt phỏng vấn" : "Thông báo không tiếp nhận"}</DialogTitle>
          <DialogDescription>
            {passing
              ? <>Thư báo đạt sẽ được gửi thật tới <strong>{candidate.email}</strong>. Bấm gửi nghĩa là HR xác nhận ứng viên đã đạt phỏng vấn.</>
              : <>Thư cảm ơn sẽ được gửi thật tới <strong>{candidate.email}</strong>. Ứng viên sẽ chuyển sang "Không tiếp nhận".</>}
          </DialogDescription>
        </DialogHeader>
        {passing ? (
          <div className="grid gap-1.5">
            <Label htmlFor="next-step">Bước tiếp theo (tùy chọn)</Label>
            <Textarea
              id="next-step"
              rows={4}
              value={nextStep}
              onChange={(e) => setNextStep(e.target.value)}
              placeholder="Để trống sẽ dùng nội dung mặc định: HR sẽ liên hệ để trao đổi hợp đồng và thủ tục nhận việc. Ví dụ: Mời anh/chị đến văn phòng ngày 16/12/2026 lúc 9:00 để ký hợp đồng thử việc."
            />
          </div>
        ) : (
          <p className="rounded-md bg-muted/50 p-3 text-[13px] text-muted-foreground">
            Thư nêu rõ hồ sơ sẽ được lưu tối đa 6 tháng kể từ ngày có kết quả, sau đó được xóa theo chính sách bảo mật.
          </p>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={decide.isPending}>
            Hủy
          </Button>
          <Button variant={passing ? "default" : "destructive"} onClick={() => decide.mutate()} disabled={decide.isPending}>
            {decide.isPending ? <Loader2 className="animate-spin" /> : null} {passing ? "Gửi thư báo đạt" : "Gửi thư cảm ơn"}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function OfferDialog({ candidate, onOpenChange }) {
  const queryClient = useQueryClient();
  const [signing, setSigning] = useState("");
  const [offerNote, setOfferNote] = useState("");
  const offer = useMutation({
    mutationFn: () =>
      api.setCandidateStatus(candidate.id, "OFFER_SENT", null, { signing: signing.trim(), offer_note: offerNote.trim() }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      toast.success(`Đã gửi thư trúng tuyển tới ${candidate.email}`);
      onOpenChange(false);
    },
    onError: (err) => toast.error(err.message),
  });

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Gửi thư trúng tuyển</DialogTitle>
          <DialogDescription>
            Thư sẽ được gửi thật tới <strong>{candidate.email}</strong>, mời ứng viên ký hợp đồng thử việc và mang giấy tờ theo. Bấm gửi nghĩa là HR xác nhận gửi thư này.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="grid gap-1.5">
            <Label htmlFor="offer-signing">Thời gian và địa điểm ký hợp đồng *</Label>
            <Textarea
              id="offer-signing"
              rows={2}
              value={signing}
              onChange={(e) => setSigning(e.target.value)}
              placeholder="Ví dụ: 9:00, thứ Ba 16/12/2026, tại Tầng 4, tòa nhà Intracom, Hà Nội"
            />
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="offer-note">Thông tin bổ sung (tùy chọn)</Label>
            <Textarea
              id="offer-note"
              rows={3}
              value={offerNote}
              onChange={(e) => setOfferNote(e.target.value)}
              placeholder="Ví dụ: Mức lương thử việc, người liên hệ khi cần hỗ trợ..."
            />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={offer.isPending}>
            Hủy
          </Button>
          <Button onClick={() => offer.mutate()} disabled={offer.isPending || !signing.trim()}>
            {offer.isPending ? <Loader2 className="animate-spin" /> : null} Gửi thư trúng tuyển
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function CandidatesPanel({ candidates, onCreateDraft, onOpenDocument }) {
  const queryClient = useQueryClient();
  const [detail, setDetail] = useState(null);
  const [inviting, setInviting] = useState(null);
  const [decision, setDecision] = useState(null);
  const [offering, setOffering] = useState(null);
  const move = useMutation({
    mutationFn: ({ id, status }) => api.setCandidateStatus(id, status),
    onSuccess: (_, v) => {
      queryClient.invalidateQueries({ queryKey: ["candidates"] });
      toast.success(`Đã chuyển sang: ${CANDIDATE_LABEL[v.status][0]}`);
    },
    onError: (err) => toast.error(err.message),
  });

  const actions = (c) => {
    if (c.contract_document_id) {
      return (
        <Button size="sm" variant="ghost" onClick={() => onOpenDocument(c.contract_document_id)}>
          <Eye /> Xem hợp đồng
        </Button>
      );
    }
    if (c.status === "INTERVIEWING" && !c.invited_at) {
      return (
        <Button size="sm" onClick={() => setInviting(c)} disabled={!c.email} title={c.email ? undefined : "Ứng viên chưa có email"}>
          <Send /> Gửi thư mời phỏng vấn
        </Button>
      );
    }
    const reject = (
      <Button size="sm" variant="ghost" onClick={() => setDecision({ candidate: c, status: "REJECTED" })} disabled={move.isPending}>
        <X /> Không tiếp nhận
      </Button>
    );
    if (c.status === "INTERVIEWING") {
      return (
        <div className="flex flex-wrap justify-end gap-1.5">
          <Button size="sm" onClick={() => setDecision({ candidate: c, status: "PASSED" })} disabled={move.isPending}>
            <Check /> Đạt phỏng vấn
          </Button>
          {reject}
        </div>
      );
    }
    if (c.status === "PASSED" || c.status === "OFFER_SENT") {
      return (
        <div className="flex flex-wrap justify-end gap-1.5">
          {c.status === "PASSED" && (
            <Button size="sm" variant="outline" onClick={() => setOffering(c)} disabled={move.isPending}>
              <Send /> Gửi thư trúng tuyển
            </Button>
          )}
          <Button size="sm" onClick={() => onCreateDraft(c)}>
            <FileText /> Tạo hợp đồng nháp
          </Button>
          {reject}
        </div>
      );
    }
    return null;
  };

  return (
    <section className="grid gap-3">
      <div className="flex items-center justify-between">
        <h2 className="text-[15px] font-semibold">Ứng viên</h2>
        <span className="text-[12.5px] text-muted-foreground">{candidates.length} hồ sơ</span>
      </div>
      {candidates.length === 0 ? (
        <p className="card p-6 text-center text-[13.5px] text-muted-foreground">Chưa có ứng viên. Bấm "Thêm ứng viên" sau khi phỏng vấn.</p>
      ) : (
        <div className="card overflow-hidden">
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead>Ứng viên</TableHead>
                <TableHead className="hidden md:table-cell">Vị trí</TableHead>
                <TableHead>Trạng thái</TableHead>
                <TableHead>AI chấm CV</TableHead>
                <TableHead className="text-right">Bước tiếp theo</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {candidates.map((c) => {
                const [label, cls] = CANDIDATE_LABEL[c.status] ?? [c.status, "bg-muted"];
                const screening = c.screening;
                const [verdictLabel, verdictCls] = screening ? SCREENING_LABEL[screening.verdict] ?? ["—", "bg-muted"] : [];
                return (
                  <TableRow key={c.id}>
                    <TableCell>
                      <span className="grid">
                        <span className="text-[14.5px] font-medium">{c.full_name}</span>
                        <span className="text-[12.5px] text-muted-foreground">{c.email ?? "chưa có email"}{c.source === "EMAIL" ? " · nhận qua email" : ""}</span>
                        {c.job_title && <span className="text-[12.5px] text-muted-foreground">{c.job_title}</span>}
                      </span>
                    </TableCell>
                    <TableCell className="hidden md:table-cell text-[13.5px]">
                      {c.position ?? c.job_title ?? "—"} · {c.department ?? "—"} · {c.branch ?? "—"}
                    </TableCell>
                    <TableCell>
                      <span className={cn("rounded-md px-2 py-0.5 text-[12px] font-medium", cls)}>{label}</span>
                      {c.status === "INTERVIEWING" && c.invited_at && (
                        <span className="mt-1 block text-[11.5px] text-muted-foreground">Đã gửi thư mời {formatDate(c.invited_at)}</span>
                      )}
                      {c.hired_employee_code &&<span className="mt-1 block font-mono text-[11.5px] text-muted-foreground">{c.hired_employee_code}</span>}
                    </TableCell>
                    <TableCell>
                      {screening ? (
                        <span className="grid gap-1">
                          <span className="text-[13px] tabular-nums">{screening.score}/100</span>
                          <span className={cn("w-fit rounded-md px-2 py-0.5 text-[12px] font-medium", verdictCls)}>{verdictLabel}</span>
                          <button type="button" className="w-fit text-[12.5px] text-primary hover:underline" onClick={() => setDetail(c)}>
                            Xem chi tiết
                          </button>
                        </span>
                      ) : c.has_cv ? (
                        <span className="text-[12.5px] text-warning">Chưa chấm được — chấm thủ công</span>
                      ) : (
                        <span className="text-[12.5px] text-muted-foreground">Không có CV</span>
                      )}
                    </TableCell>
                    <TableCell>{actions(c)}</TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}
      {detail && <ScreeningDetailDialog candidate={detail} onClose={() => setDetail(null)} />}
      {inviting && <InviteDialog candidate={inviting} onOpenChange={(open) => !open && setInviting(null)} />}
      {offering && <OfferDialog candidate={offering} onOpenChange={(open) => !open && setOffering(null)} />}
      {decision && (
        <DecisionDialog candidate={decision.candidate} status={decision.status} onOpenChange={(open) => !open && setDecision(null)} />
      )}
    </section>
  );
}

/* ------------------------------------------------------------------ */
/* Nhân viên thử việc: xét kết quả → hợp đồng chính thức                */
/* ------------------------------------------------------------------ */

function probationStatus(e) {
  if (e.probation_days === 0) return ["Hợp đồng ghi thử việc 0 ngày, cần kiểm tra", "bg-destructive/10 text-destructive"];
  if (e.last_decision === "PASS") return ["Đã đạt, chờ ký hợp đồng chính thức", "bg-success/10 text-success"];
  if (e.last_decision === "FAIL") return ["Không đạt", "bg-destructive/10 text-destructive"];
  if (!e.ended) return [`Đang thử việc đến ${formatDate(e.probation_end)}`, "bg-muted text-muted-foreground"];
  return ["Đã hết thử việc, chờ xét", "bg-warning/10 text-warning"];
}

function ReviewProbationDialog({ employee, onOpenChange }) {
  const queryClient = useQueryClient();
  const [decision, setDecision] = useState(null);
  const [note, setNote] = useState("");
  const review = useMutation({
    mutationFn: () => api.reviewProbation(employee.id, decision, note.trim()),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ["probation"] });
      toast.success(res.message ?? "Đã ghi nhận kết quả xét thử việc");
      onOpenChange(false);
    },
    onError: (err) => toast.error(err.message),
  });

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Xét kết quả thử việc</DialogTitle>
          <DialogDescription>
            {employee.full_name} · {employee.position ?? "—"}. Kết quả ĐẠT cho phép tạo hợp đồng chính thức. KHÔNG ĐẠT chỉ được ghi nhận; việc chấm dứt thử việc làm theo quy trình riêng.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="flex gap-2">
            <Button variant={decision === "PASS" ? "default" : "outline"} onClick={() => setDecision("PASS")}>
              <Check /> Đạt
            </Button>
            <Button variant={decision === "FAIL" ? "destructive" : "outline"} onClick={() => setDecision("FAIL")}>
              <X /> Không đạt
            </Button>
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="probation-note">Nhận xét (tùy chọn)</Label>
            <Textarea id="probation-note" rows={3} value={note} onChange={(e) => setNote(e.target.value)} />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)} disabled={review.isPending}>
            Hủy
          </Button>
          <Button onClick={() => review.mutate()} disabled={review.isPending || !decision}>
            {review.isPending ? <Loader2 className="animate-spin" /> : null} Ghi nhận kết quả
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function ProbationPanel({ onCreateOfficial }) {
  const [reviewing, setReviewing] = useState(null);
  const probation = useQuery({ queryKey: ["probation"], queryFn: () => api.probationEmployees() });
  const rows = probation.data ?? [];

  return (
    <section className="grid gap-3">
      <div className="flex items-center justify-between">
        <h2 className="text-[15px] font-semibold">Nhân viên thử việc</h2>
        <span className="text-[12.5px] text-muted-foreground">{rows.length} người</span>
      </div>
      {probation.isPending ? (
        <LoadingState />
      ) : rows.length === 0 ? (
        <p className="card p-6 text-center text-[13.5px] text-muted-foreground">Không có nhân viên đang thử việc.</p>
      ) : (
        <div className="card overflow-hidden">
          <Table>
            <TableHeader>
              <TableRow className="hover:bg-transparent">
                <TableHead>Nhân viên</TableHead>
                <TableHead className="hidden md:table-cell">Vị trí</TableHead>
                <TableHead>Hết thử việc</TableHead>
                <TableHead>Tình trạng</TableHead>
                <TableHead className="text-right">Bước tiếp theo</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.map((e) => {
                const [label, cls] = probationStatus(e);
                return (
                  <TableRow key={e.id}>
                    <TableCell>
                      <span className="grid">
                        <span className="text-[14.5px] font-medium">{e.full_name}</span>
                        <span className="font-mono text-[12px] text-muted-foreground">{e.employee_code}</span>
                      </span>
                    </TableCell>
                    <TableCell className="hidden md:table-cell text-[13.5px]">
                      {e.position ?? "—"} · {e.department ?? "—"}
                    </TableCell>
                    <TableCell className="text-[13.5px] tabular-nums">{e.probation_end ? formatDate(e.probation_end) : "—"}</TableCell>
                    <TableCell>
                      <span className={cn("rounded-md px-2 py-0.5 text-[12px] font-medium", cls)}>{label}</span>
                    </TableCell>
                    <TableCell>
                      <div className="flex flex-wrap justify-end gap-1.5">
                        {e.can_review && (
                          <Button size="sm" variant="outline" onClick={() => setReviewing(e)}>
                            <Check /> Xét kết quả
                          </Button>
                        )}
                        {e.can_create_official && (
                          <Button size="sm" onClick={() => onCreateOfficial(e)}>
                            <FileText /> Tạo hợp đồng chính thức
                          </Button>
                        )}
                      </div>
                    </TableCell>
                  </TableRow>
                );
              })}
            </TableBody>
          </Table>
        </div>
      )}
      {reviewing && <ReviewProbationDialog employee={reviewing} onOpenChange={(open) => !open && setReviewing(null)} />}
    </section>
  );
}

/* ------------------------------------------------------------------ */
/* Trang                                                                */
/* ------------------------------------------------------------------ */

export default function ContractDocumentsPage() {
  const { data = [], isPending, error, refetch } = useQuery({ queryKey: ["contract-documents"], queryFn: () => api.contractDocuments() });
  const template = useTemplateDownload();
  const [filter, setFilter] = useState("PENDING_REVIEW");
  const [query, setQuery] = useState("");
  const [uploading, setUploading] = useState(false);
  const [openId, setOpenId] = useState(null);
  // null: đóng; { id: null, candidateId, prefill }: tạo nháp cho ứng viên; { id, raw }: sửa hồ sơ nháp
  const [candidate, setCandidate] = useState(null);
  const [addingCandidate, setAddingCandidate] = useState(false);
  const candidates = useQuery({ queryKey: ["candidates"], queryFn: () => api.candidates() });

  const count = (s) => (s === "ALL" ? data.length : data.filter((d) => d.status === s).length);
  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    return data.filter(
      (d) =>
        (filter === "ALL" || d.status === filter) &&
        (!q || [d.full_name, d.email, d.contract_number, d.position, d.department, d.hired_employee_code].some((v) => String(v ?? "").toLowerCase().includes(q))),
    );
  }, [data, filter, query]);

  return (
    <div className="space-y-10">
      <PageHeader
        eyebrow="Nhân sự"
        title="Hồ sơ hợp đồng"
        description="Mọi tài khoản nhân viên được tạo từ một hợp đồng hợp lệ: thêm ứng viên (đọc CCCD) hoặc tải lên → kiểm tra theo BLLĐ 2019 → in, ký, đối chiếu bản scan → duyệt."
        actions={
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" onClick={() => setUploading(true)}>
              <FileUp /> Tải lên hợp đồng
            </Button>
            <Button onClick={() => setAddingCandidate(true)}>
              <UserPlus /> Thêm ứng viên
            </Button>
          </div>
        }
      />

      {error ? (
        <ErrorState error={error} onRetry={refetch} />
      ) : isPending ? (
        <LoadingState rows={5} />
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
            <RevealGroup step={70} itemClassName="h-full">
              <StatTile label="Chờ kiểm tra" value={count("PENDING_REVIEW")} icon={FileClock} hint="Cần đối chiếu & duyệt" />
              <StatTile
                label="Thiếu scan"
                value={data.filter((d) => d.status === "PENDING_REVIEW" && !d.has_scan).length}
                icon={ScanLine}
                hint="Chưa thể duyệt"
              />
              <StatTile label="Đã duyệt" value={count("APPROVED")} icon={FileCheck2} hint="Đã tạo tài khoản" />
              <StatTile label="Từ chối" value={count("REJECTED")} icon={FileX2} hint="Có ghi lý do" />
            </RevealGroup>
          </div>

          <Reveal delay={40}>
            <InboundPanel />
          </Reveal>

          <Reveal delay={60}>
            <CandidatesPanel
              candidates={candidates.data ?? []}
              onCreateDraft={(c) =>
                setCandidate({
                  id: null,
                  candidateId: c.id,
                  prefill: { full_name: c.full_name, email: c.email ?? "", phone: c.phone ?? "", position: c.position ?? "", department: c.department ?? "", branch: c.branch ?? "" },
                })
              }
              onOpenDocument={(docId) => setOpenId(docId)}
            />
          </Reveal>

          <Reveal delay={80}>
            <ProbationPanel
              onCreateOfficial={(e) => setCandidate({ id: null, userId: e.id, prefill: e.prefill ?? {} })}
            />
          </Reveal>

          <Reveal delay={100}>
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <Segmented
                value={filter}
                onValueChange={setFilter}
                label="Lọc theo trạng thái"
                options={FILTERS.map((s) => ({ value: s, label: s === "ALL" ? "Tất cả" : DOCUMENT_STATUS[s].label, count: count(s) }))}
              />
              <SearchField value={query} onChange={setQuery} placeholder="Tên, email, số HĐ, mã NV" label="Tìm hồ sơ hợp đồng" className="md:w-80" />
            </div>
          </Reveal>

          {filtered.length === 0 ? (
            <EmptyState
              icon={FileText}
              title={data.length === 0 ? "Chưa có hồ sơ hợp đồng" : "Không có hồ sơ phù hợp"}
              description="Thêm ứng viên bằng ảnh CCCD để tạo hợp đồng nháp, hoặc tải lên hợp đồng đã điền theo mẫu."
              action={
                <Button onClick={() => setAddingCandidate(true)}>
                  <UserPlus /> Thêm ứng viên
                </Button>
              }
            />
          ) : (
            <Reveal delay={160}>
              <div className="card overflow-hidden">
                <Table>
                  <TableHeader>
                    <TableRow className="hover:bg-transparent">
                      <TableHead>Người lao động</TableHead>
                      <TableHead className="hidden md:table-cell">Vị trí · Lương</TableHead>
                      <TableHead>Kiểm tra</TableHead>
                      <TableHead className="hidden lg:table-cell">Người tải lên</TableHead>
                      <TableHead>Trạng thái</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {filtered.map((d) => {
                      const issues = issueCount(d.validation);
                      return (
                        <TableRow key={d.id} className="cursor-pointer" onClick={() => setOpenId(d.id)}>
                          <TableCell>
                            <button type="button" className="grid text-left" onClick={() => setOpenId(d.id)}>
                              <span className="text-[15px] font-medium">{d.full_name ?? "—"}</span>
                              <span className="text-[12.5px] text-muted-foreground">
                                <span className="font-mono">{d.contract_number ?? `#${d.id}`}</span> · {d.email ?? "chưa có email"}
                              </span>
                            </button>
                          </TableCell>
                          <TableCell className="hidden md:table-cell">
                            <span className="grid">
                              <span className="text-[14px]">
                                {d.position ?? "—"} · {d.department ?? "—"}
                              </span>
                              <span className="text-[12.5px] text-muted-foreground tabular-nums">{d.base_salary ? formatMoney(d.base_salary) : "—"}</span>
                            </span>
                          </TableCell>
                          <TableCell>
                            <span className="grid gap-0.5 text-[12.5px]">
                              <span className={cn(issues ? "text-warning" : "text-success")}>
                                {d.validation?.ok === false ? "Vi phạm" : issues ? `Thiếu ${issues} mục` : "Đủ thông tin"}
                              </span>
                              <span className={cn(d.has_scan ? "text-muted-foreground" : "text-warning")}>{d.has_scan ? "Có scan" : "Chưa có scan"}</span>
                            </span>
                          </TableCell>
                          <TableCell className="hidden text-[13px] text-muted-foreground lg:table-cell">
                            {d.uploader_name ?? "—"} · {formatDate(d.created_at)}
                          </TableCell>
                          <TableCell>
                            <StatusBadge map={DOCUMENT_STATUS} status={d.status} />
                            {d.hired_employee_code && <span className="mt-1 block font-mono text-[11.5px] text-muted-foreground">{d.hired_employee_code}</span>}
                          </TableCell>
                        </TableRow>
                      );
                    })}
                  </TableBody>
                </Table>
              </div>
            </Reveal>
          )}
        </>
      )}

      <UploadDialog
        open={uploading}
        onOpenChange={setUploading}
        onUploaded={(docId) => {
          setUploading(false);
          setOpenId(docId);
        }}
        onDownloadTemplate={() => template.mutate()}
        templatePending={template.isPending}
      />
      <AddCandidateDialog open={addingCandidate} onOpenChange={setAddingCandidate} />
      {candidate && (
        <CandidateDialog
          target={candidate}
          onClose={() => setCandidate(null)}
          onSaved={(docId) => {
            setCandidate(null);
            setOpenId(docId);
          }}
        />
      )}
      <DocumentDialog
        id={openId}
        onClose={() => setOpenId(null)}
        onEdit={(doc) => {
          setOpenId(null);
          setCandidate({ id: doc.id, raw: doc.raw });
        }}
      />
    </div>
  );
}
