# NVIDIA nemotron-3.5-lightning-30b-a3b — data-derived price

## Baseline (config/ai.php)
- Gemini `gemini-3.5-flash-lite`: **$0.30 input / $2.50 output per 1M tokens**.

## Benchmark token consumption (means per answer)
| Question | Gemini primary (in/out) | NVIDIA (in/out) | NVIDIA token penalty |
|---|---|---|---|
| General | 57 / 4 (61) | 71 / 5 (76) | +24.6% |
| Tool    | 147 / 10 (157) | 394 / 15 (409) | +160.5% |
| Paired  | 204 / 14 (218) | 465 / 20 (485) | **2.225x** |

## Step 1 — Gemini blended cost per paired answer
- General: (57 x 0.30 + 4 x 2.50) / 1e6 = $0.0000271
- Tool:    (147 x 0.30 + 10 x 2.50) / 1e6 = $0.0000691
- Paired = $0.0000962 over 218 tokens
- **Gemini blended = $0.4413 per 1M tokens**

## Step 2 — Cost-parity NVIDIA blended price
`parity = 0.4413 / 2.225 = $0.1984 per 1M`

## Step 3 — Speed premium
- Gemini mean latency: 1897.2 ms
- NVIDIA mean latency: 1261.7 ms
- Speed ratio = 1897.2 / 1261.7 = **1.504** (NVIDIA 33.5% faster)
- Conservative damping: `sqrt(1.504) = 1.226`

`recommended blended = 0.1984 x 1.226 = $0.2432 per 1M`

## Step 4 — Split into input/output
Using Gemini's output:input price ratio (8.333) and NVIDIA's benchmark token mix (465 in / 20 out):
- input = 0.2432 x 485 / (465 + 20 x 8.333) = **$0.1868**
- output = 0.1868 x 8.333 = **$1.5563**

## Recommended price
> **$0.19 input / $1.55 output per 1M tokens** (≈ $0.24 blended; ~38% below Gemini's $0.30/$2.50).
> KES at 130: **KSh 24.7 input / KSh 201.5 output per 1M**.

## Sensitivity
| Scenario | Blended /1M | Input /1M | Output /1M |
|---|---|---|---|
| Cost parity (no speed premium) | $0.1984 | $0.1523 | $1.2691 |
| **sqrt speed premium (recommended)** | **$0.2432** | **$0.1868** | **$1.5563** |
| Full speed premium | $0.2983 | $0.2290 | $1.9084 |

Caveat: n=5 per cell, one prompt per question type. Treat as a directional, reproducible starting price; revisit with broader prompt coverage. Not applied to config/ai.php.
