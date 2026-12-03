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

/**
 * Có chuyển động đủ lớn so với khung hình đầu tiên không. Mỗi mẫu là {w: chiều rộng khung mặt, cx: tâm ngang}.
 * Đủ nếu mặt đổi kích thước (đưa lại gần hoặc ra xa) ít nhất 25%, hoặc tâm mặt dịch ngang ít nhất 25% chiều rộng
 * (nghiêng hoặc quay đầu). Ảnh tĩnh không tự đổi kích thước hay vị trí nên không qua được.
 */
export function hasMotion(samples, { scaleChange = 0.25, shiftRatio = 0.25 } = {}) {
  const valid = samples.filter((s) => s && s.w > 0);
  if (valid.length < 2) return false;
  const first = valid[0];
  return valid.some((s) => {
    const scale = s.w / first.w;
    const shift = Math.abs(s.cx - first.cx) / first.w;
    return scale >= 1 + scaleChange || scale <= 1 - scaleChange || shift >= shiftRatio;
  });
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
        faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URI),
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
    .withFaceLandmarks(false)
    .withFaceDescriptor();
  return result ? Array.from(result.descriptor) : null;
}

/**
 * Chụp có thử thách sống: người dùng phải đưa mặt lại gần/ra xa camera hoặc nghiêng đầu trong lúc chụp.
 * Chuyển động đo bằng khung bao quanh mặt (ổn định hơn điểm mắt). Chỉ trả về đặc trưng khi có chuyển động
 * và đủ khung có mặt. Đây là kiểm tra phía trình duyệt, máy chủ không xem được ảnh.
 */
export async function captureWithMotion(videoEl, { timeoutMs = 9000, intervalMs = 100, onProgress } = {}) {
  const faceapi = await loadFaceModels();
  const options = new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 });
  const started = Date.now();
  const descriptors = [];
  const samples = [];
  let faces = 0;
  while (Date.now() - started < timeoutMs) {
    // Đặc trưng dùng mô hình tiny như khi đăng ký, để khớp với hồ sơ đã lưu.
    // Đặc trưng dùng mô hình 68 điểm đầy đủ (căn mặt chính xác hơn mô hình tiny). Đổi mô hình nên mọi hồ sơ cũ phải đăng ký lại.
    const result = await faceapi.detectSingleFace(videoEl, options).withFaceLandmarks(false).withFaceDescriptor();
    let moved = hasMotion(samples);
    if (result) {
      faces += 1;
      const box = result.detection.box;
      samples.push({ w: box.width, cx: box.x + box.width / 2 });
      moved = hasMotion(samples);
      // Chỉ lấy trung bình khung lúc mặt còn đứng yên: khung đang di chuyển có góc mặt khác nhau
      // làm vector trung bình kém ổn định và dễ gần với khuôn mặt người khác.
      if (!moved) descriptors.push(Array.from(result.descriptor));
    }
    const first = samples[0];
    const last = samples[samples.length - 1];
    onProgress?.({
      faces,
      scale: first && last ? last.w / first.w : null,
      shift: first && last ? Math.abs(last.cx - first.cx) / first.w : null,
      moved,
    });
    if (moved && descriptors.length >= MIN_FRAMES_WITH_FACE) {
      return averageDescriptors(descriptors);
    }
    if (moved && descriptors.length < MIN_FRAMES_WITH_FACE && last) {
      // Mặt đã đổi vị trí trước khi đủ khung đứng yên: lấy vị trí hiện tại làm mốc mới và chụp lại.
      samples.splice(0, samples.length, last);
    }
    await new Promise((resolve) => setTimeout(resolve, intervalMs));
  }
  throw new Error("Chưa thấy chuyển động. Hãy đưa mặt lại gần hoặc ra xa camera, hoặc nghiêng đầu sang một bên, rồi thử lại.");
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
