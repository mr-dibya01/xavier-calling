export function resampleLinear16(pcm: Buffer, fromRate: number, toRate: number) {
  if (fromRate === toRate) return pcm;
  const samples = Math.floor(pcm.length / 2);
  if (samples <= 1) return pcm;
  const outSamples = Math.max(1, Math.floor((samples * toRate) / fromRate));
  const out = Buffer.alloc(outSamples * 2);
  for (let index = 0; index < outSamples; index += 1) {
    const source = (index * fromRate) / toRate;
    const left = Math.floor(source);
    const right = Math.min(left + 1, samples - 1);
    const fraction = source - left;
    const a = pcm.readInt16LE(left * 2);
    const b = pcm.readInt16LE(right * 2);
    const mixed = Math.round(a + (b - a) * fraction);
    out.writeInt16LE(Math.max(-32768, Math.min(32767, mixed)), index * 2);
  }
  return out;
}

export function stripWavHeader(audio: Buffer) {
  if (audio.subarray(0, 4).toString("ascii") !== "RIFF") return audio;
  const data = audio.indexOf("data");
  if (data < 0) return audio;
  return audio.subarray(data + 8);
}

export function chunkAudio(audio: Buffer, chunkBytes = 3200) {
  const size = chunkBytes - (chunkBytes % 320);
  const chunks: Buffer[] = [];
  for (let offset = 0; offset < audio.length; offset += size) {
    let slice = audio.subarray(offset, offset + size);
    if (slice.length % 320 !== 0) {
      const padded = Buffer.alloc(slice.length + (320 - (slice.length % 320)));
      slice.copy(padded);
      slice = padded;
    }
    chunks.push(slice);
  }
  return chunks;
}
