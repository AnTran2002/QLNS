/**
 * Chấm công khuôn mặt: tiện ích dùng chung.
 * - Phần thuần (averageDescriptors, isValidCidr, formatClock) để kiểm thử bằng Vitest, không cần camera.
 * - Phần trình duyệt (loadFaceModels, captureAverageDescriptor) tải model từ /models và đọc camera.
 *   Ảnh KHÔNG rời khỏi trình duyệt; chỉ 128 số đặc trưng được gửi lên máy chủ.
 */

export const DESCRIPTOR_SIZE = 128;
export const MIN_FRAMES_WITH_FACE = 3;

/** Trung bình nhiều đặc trưng để giảm nhiễu khi chụp. Ném lỗi nếu rỗng hoặc sai kích thước. */
export function averageDescriptors(list) {
  if (!Array.isArray(list) || list.length === 0) throw new Error("Không có mẫu khuôn mặt nào");
  const sums = new Array(DESCRIPTOR_SIZE).fill(0);
  for (const d of list) {
    if (!Array.isArray(d) || d.length !== DESCRIPTOR_SIZE) throw new Error("Đặc trưng khuôn mặt không hợp lệ");
    for (let i = 0; i < DESCRIPTOR_SIZE; i += 1) sums[i] += Number(d[i]);
  }
  return sums.map((s) => s / list.length);
}

function isIPv4(addr) {
  const parts = addr.split(".");
  return parts.length === 4 && parts.every((p) => /^\d{1,3}$/.test(p) && Number(p) <= 255);
}

function isIPv6(addr) {
  return addr.includes(":") && /^[0-9a-fA-F:]+$/.test(addr) && addr.split("::").length <= 2;
}

/** Kiểm tra IP hoặc dải CIDR phía client (máy chủ vẫn kiểm tra lại bằng inet_pton). */
export function isValidCidr(value) {
  const v = String(value ?? "").trim();
  if (!v) return false;
  const [addr, bits, extra] = v.split("/");
  if (extra !== undefined) return false;
  if (isIPv4(addr)) return bits === undefined || (/^\d{1,2}$/.test(bits) && Number(bits) <= 32);
  if (isIPv6(addr)) return bits === undefined || (/^\d{1,3}$/.test(bits) && Number(bits) <= 128);
  return false;
}

/** "08:31:05" → "08:31". Chuỗi rỗng hoặc null → "—". */
export function formatClock(value) {
  if (!value) return "—";
  return String(value).slice(0, 5);
}

const MODEL_URI = "/models";
let modelsPromise = null;

/** Tải 3 model (phát hiện mặt, 68 điểm mốc, đặc trưng). Chỉ tải một lần. */
export function loadFaceModels() {
  if (!modelsPromise) {
    modelsPromise = import("@vladmandic/face-api").then(async (faceapi) => {
      await Promise.all([
        faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URI),
        faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODEL_URI),
        faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URI),
      ]);
      return faceapi;
    });
    modelsPromise.catch(() => {
      modelsPromise = null;
    });
  }
  return modelsPromise;
}

/** Đặc trưng của khuôn mặt đang nhìn thấy trong video, hoặc null nếu không thấy. */
export async function captureDescriptor(videoEl) {
  const faceapi = await loadFaceModels();
  const result = await faceapi
    .detectSingleFace(videoEl, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 }))
    .withFaceLandmarks(true)
    .withFaceDescriptor();
  return result ? Array.from(result.descriptor) : null;
}

/** Chụp nhiều khung hình, lấy trung bình các khung thấy mặt. Ném lỗi nếu quá ít khung. */
export async function captureAverageDescriptor(videoEl, { frames = 5, intervalMs = 250 } = {}) {
  const samples = [];
  for (let i = 0; i < frames; i += 1) {
    const d = await captureDescriptor(videoEl);
    if (d) samples.push(d);
    await new Promise((resolve) => setTimeout(resolve, intervalMs));
  }
  if (samples.length < MIN_FRAMES_WITH_FACE) {
    throw new Error("Không nhận diện được khuôn mặt. Hãy nhìn thẳng vào camera, đủ sáng, rồi thử lại.");
  }
  return averageDescriptors(samples);
}
