import { describe, expect, it } from "vitest";
import { countWorkdays, validateReport, validateWorkLocation } from "@/pages/employee/remote-work";
import { rejectNoteError } from "@/pages/admin/remote-review";

const base = { type: "REMOTE", start: "2026-12-07", end: "2026-12-10", purpose: "Làm việc từ xa tập trung dự án", today: "2026-12-02", remainingDays: 4 };

describe("Đếm ngày làm việc", () => {
  it("bỏ qua thứ Bảy và Chủ nhật", () => {
    expect(countWorkdays("2026-12-07", "2026-12-13")).toBe(5);
    expect(countWorkdays("2026-12-05", "2026-12-06")).toBe(0);
  });
});

describe("Kiểm tra phiếu từ xa và công tác", () => {
  it("phiếu từ xa 4 ngày hợp lệ khi còn đủ hạn mức", () => {
    expect(validateWorkLocation(base)).toBe("");
  });

  it("vượt hạn mức còn lại trong tháng bị chặn", () => {
    expect(validateWorkLocation({ ...base, remainingDays: 1 })).toMatch(/Chỉ còn 1 ngày/);
  });

  it("phiếu từ xa 5 ngày bị chặn", () => {
    expect(validateWorkLocation({ ...base, end: "2026-12-11" })).toMatch(/tối đa 4 ngày/);
  });

  it("phiếu bắt đầu trước hôm nay bị chặn", () => {
    expect(validateWorkLocation({ ...base, start: "2026-11-20", end: "2026-11-20" })).toMatch(/trước ngày bắt đầu/);
  });

  it("công tác dài hơn 31 ngày làm việc bị chặn, công tác 10 ngày hợp lệ", () => {
    expect(validateWorkLocation({ ...base, type: "BUSINESS_TRIP", start: "2026-12-07", end: "2027-03-31" })).toMatch(/tối đa 31/);
    expect(validateWorkLocation({ ...base, type: "BUSINESS_TRIP", start: "2026-12-07", end: "2026-12-18" })).toBe("");
  });

  it("mục đích quá ngắn bị chặn", () => {
    expect(validateWorkLocation({ ...base, purpose: "ngắn" })).toMatch(/10 đến 500/);
  });
});

describe("Báo cáo tuần và từ chối phiếu", () => {
  it("báo cáo dưới 50 ký tự bị chặn", () => {
    expect(validateReport("Làm việc từ xa")).not.toBe("");
    expect(validateReport("x".repeat(60))).toBe("");
  });

  it("từ chối cần lý do tối thiểu 3 ký tự", () => {
    expect(rejectNoteError("  ab ")).not.toBe("");
    expect(rejectNoteError("Chưa có kế hoạch rõ ràng")).toBe("");
  });
});
