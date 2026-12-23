import os
from pathlib import Path

from sarvamai import SarvamAI

env_path = Path(__file__).with_name(".env")
if env_path.exists():
    for raw in env_path.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        name, value = line.split("=", 1)
        name = name.strip()
        value = value.strip().strip('"').strip("'")
        if name and name not in os.environ:
            os.environ[name] = value

if not os.environ.get("SARVAM_API_KEY", "").strip():
    raise SystemExit("Put SARVAM_API_KEY in .env, then run this script again.")

client = SarvamAI()
response = client.chat.completions(
    model="sarvam-105b-conversations",
    messages=[{"role": "user", "content": "Say hello in one short sentence."}],
)
print(response.choices[0].message.content)
