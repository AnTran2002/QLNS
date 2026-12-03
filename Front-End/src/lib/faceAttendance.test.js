import { describe, expect, it } from "vitest";
import { averageDescriptors, DESCRIPTOR_SIZE, formatClock, hasMotion, isValidCidr } from "@/lib/faceAttendance";

describe("hasMotion: chuyển động của khung mặt", () => {
  it("đưa mặt lại gần (khung to lên ít nhất 25%) là có chuyển động", () => {
    expect(hasMotion([{ w: 100, cx: 200 }, { w: 130, cx: 200 }])).toBe(true);
  });

  it("đưa mặt ra xa (khung nhỏ đi ít nhất 25%) là có chuyển động", () => {
    expect(hasMotion([{ w: 100, cx: 200 }, { w: 70, cx: 200 }])).toBe(true);
  });

  it("nghiêng đầu, tâm mặt dịch ngang ít nhất 25% chiều rộng là có chuyển động", () => {
    expect(hasMotion([{ w: 100, cx: 200 }, { w: 100, cx: 230 }])).toBe(true);
  });

  it("ảnh tĩnh (khung không đổi) không được tính là chuyển động", () => {
    expect(hasMotion([{ w: 100, cx: 200 }, { w: 101, cx: 201 }, { w: 99, cx: 199 }])).toBe(false);
  });

  it("chuyển động nhỏ dưới ngưỡng không được tính", () => {
    expect(hasMotion([{ w: 100, cx: 200 }, { w: 110, cx: 210 }])).toBe(false);
  });

  it("ít hơn hai mẫu hoặc không có khung mặt thì chưa đủ", () => {
    expect(hasMotion([{ w: 100, cx: 200 }])).toBe(false);
    expect(hasMotion([])).toBe(false);
  });
});

describe("averageDescriptors", () => {
  it("lấy trung bình từng chiều của các mẫu", () => {
    const a = Array(DESCRIPTOR_SIZE).fill(0.2);
    const b = Array(DESCRIPTOR_SIZE).fill(0.4);
    const avg = averageDescriptors([a, b]);
    expect(avg).toHaveLength(DESCRIPTOR_SIZE);
    expect(avg[0]).toBeCloseTo(0.3, 10);
    expect(avg[127]).toBeCloseTo(0.3, 10);
  });

  it("từ chối danh sách rỗng hoặc mẫu sai kích thước", () => {
    expect(() => averageDescriptors([])).toThrow();
    expect(() => averageDescriptors([[0.1, 0.2]])).toThrow();
  });
});

describe("isValidCidr", () => {
  it.each(["203.0.113.0/24", "203.0.113.10", "127.0.0.1/32", "::1/128", "2001:db8::/32"])("nhận %s", (v) => {
    expect(isValidCidr(v)).toBe(true);
  });

  it.each(["", "abc", "203.0.113.0/40", "203.0.113/24", "10.0.0.1/", "300.1.1.1/24", "203.0.113.0/24/8", "::1/129"])("từ chối %s", (v) => {
    expect(isValidCidr(v)).toBe(false);
  });
});

describe("formatClock", () => {
  it("cắt giây và xử lý giá trị rỗng", () => {
    expect(formatClock("08:31:05")).toBe("08:31");
    expect(formatClock(null)).toBe("—");
    expect(formatClock("")).toBe("—");
  });
});
