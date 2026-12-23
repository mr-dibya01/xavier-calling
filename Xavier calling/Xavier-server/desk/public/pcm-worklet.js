class PcmWorklet extends AudioWorkletProcessor {
  constructor() {
    super();
    this.buffer = [];
    this.carry = 0;
    this.ratio = sampleRate / 16000;
  }

  process(inputs) {
    const channel = inputs[0] && inputs[0][0];
    if (!channel) return true;
    for (let index = 0; index < channel.length; index += 1) {
      this.carry += 1;
      if (this.carry < this.ratio) continue;
      this.carry -= this.ratio;
      const sample = Math.max(-1, Math.min(1, channel[index]));
      this.buffer.push(sample < 0 ? sample * 0x8000 : sample * 0x7fff);
      if (this.buffer.length >= 1600) {
        const pcm = new Int16Array(this.buffer);
        this.buffer = [];
        this.port.postMessage(pcm.buffer, [pcm.buffer]);
      }
    }
    return true;
  }
}

registerProcessor("pcm-worklet", PcmWorklet);
