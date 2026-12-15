# RUN-2026-12-16-MODEL-BENCH

## Design
- 3 targets: Gemini primary (`gemini-3.5-flash-lite`), Gemini fallback alias (`gemini-flash-lite-latest`), NVIDIA (`nvidia/nemotron-3.5-lightning-30b-a3b`).
- 2 questions: Q1 general pro-rata Q&A (ground truth 1080), Q2 tool calling (expected `sms_balance`).
- 5 runs per cell; 7s spacing on the clean re-run to respect free-tier RPM.
- Metrics: accuracy, reliability (completed + no error), latency ms, prompt/completion/total tokens.

## Results (consolidated)
| Target | Accuracy | Reliability | Latency mean (95% CI) | Tokens/run |
|---|---|---|---|---|
| Gemini primary | 100% | 100% | 1897.2 ms [1522.6, 2271.8] | 109 |
| Gemini alias | 100% | 100% | 2051.2 ms [1122.6, 2979.8] | 102 |
| NVIDIA | 100% | 100% | 1261.7 ms [1196.2, 1327.2] | 242.5 |

Deltas vs Gemini primary:
- Gemini alias: latency +8.1%, tokens -6.4%, accuracy 0.
- NVIDIA: latency **-33.5%** (faster), tokens **+122.5%**, accuracy 0.

## Statistical notes
- Accuracy is at ceiling (100% all) after removing a 429 burst artefact and a split-number formatting artefact.
- NVIDIA latency is the only mean whose 95% CI does not overlap Gemini primary -> statistically distinguishable speed advantage at ~95% with n=10.
- Latency consistency (CV): NVIDIA 7.3% < Gemini primary 27.6% < Gemini alias 63.3%.
- Token inefficiency is concentrated in tool schemas: tool prompt 394 vs 147 tokens (2.68x).

## Pricing
Recommended NVIDIA price: **$0.19 input / $1.55 output per 1M** (sqrt-speed-premium cost parity). Derivation in `pricing-report.md`, machine data in `analysis.json`.

## Caveats
- Small n (5 per cell); one prompt per question type.
- Two Gemini IDs are the same underlying family; the alias route differs mainly in throttling and tool prompt tokenization.
- No application code changed; pricing is advisory.
