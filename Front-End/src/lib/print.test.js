import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { printPayslip } from "@/lib/print";

describe("printPayslip", () => {
  let win;
  beforeEach(() => {
    document.body.innerHTML = '<div id="payslip-print"><p>Thực nhận 3.000.000đ</p></div>';
    win = {
      document: { open: vi.fn(), write: vi.fn(), close: vi.fn() },
      focus: vi.fn(),
      print: vi.fn(),
      onload: null,
    };
    vi.spyOn(window, "open").mockReturnValue(win);
    vi.useFakeTimers();
  });
  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it("đưa nội dung phiếu lương sang cửa sổ in và in đúng một lần", () => {
    printPayslip();
    const html = win.document.write.mock.calls[0][0];
    expect(html).toContain("Thực nhận 3.000.000đ");
    expect(html).toContain("animation: none");
    win.onload();
    vi.runAllTimers();
    expect(win.print).toHaveBeenCalledTimes(1);
  });

  it("không có khu vực phiếu thì in trực tiếp", () => {
    document.body.innerHTML = "";
    const print = vi.spyOn(window, "print").mockImplementation(() => {});
    printPayslip();
    expect(print).toHaveBeenCalledTimes(1);
    expect(window.open).not.toHaveBeenCalled();
  });
});
