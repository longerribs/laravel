# Router Health & Telemetry

Once a router is registered in ALPHACONNECT, its detail page gives you a live view of how the router is performing. This guide explains what each metric means and how to use them in your day-to-day work.

---

## Opening the Router Detail Page

From **Routers & NAS**, find the router card and click **Open Router →** in the bottom-right corner of the card, or click the router's name.

---

## Summary Cards (Top Row)

The six cards at the top of the detail page give you an at-a-glance status check.

| Card | What it shows |
|---|---|
| **Registered Users** | Total subscribers linked to this router |
| **Active Users** | Subscribers with an active, non-suspended service |
| **Data This Month** | Total data transferred through this router in the current calendar month (GB) |
| **Revenue MTD** | Hotspot payments processed through this router this month |
| **30D Uptime** | Percentage of the last 30 days the router was reachable |
| **Health Score** | A composite 0–100 score combining heartbeat, tunnel, API, and RADIUS signals |

> [!TIP]
> A **Health Score** below 80 means at least one connectivity signal is degraded. Click into the **Diagnosis** tab to see which one.

---

## Live Telemetry Cards

Below the summary cards, five sparkline cards update in near-real time:

| Card | What it tracks |
|---|---|
| **CPU Load** | Percentage of CPU being used. A healthy router typically stays below 50% at peak. |
| **Memory** | RAM used vs. total RAM. High memory can slow authentication. |
| **PPPoE Online** | Current number of active PPPoE sessions |
| **Hotspot Live** | Current number of hotspot sessions |
| **Uptime** | How long the router has been running since its last reboot |

Each card shows the current value, peak, and average over your selected time window (1 hour, 24 hours, 7 days, or 1 month).

---

## Status Badges (Router Card)

Each router card on the list page shows coloured status badges:

| Badge | Colour | Meaning |
|---|---|---|
| **Online** | Green | Router is reachable and sending heartbeats |
| **Offline** | Red | Router has not sent a heartbeat recently |
| **Pending** | Yellow | Router was added but has not yet completed provisioning |
| **Hotspot** | Blue | Hotspot service is configured and active |
| **PPPoE** | Purple | PPPoE service is configured and active |
| **Alerts** | Orange | One or more signals (tunnel, API, RADIUS) need attention |

---

## Tabs on the Detail Page

| Tab | What you find there |
|---|---|
| **System** | Bandwidth, CPU/memory charts, SNMP availability, and packet-loss graph |
| **Reports** | Usage and session summaries |
| **Users** | List of subscribers currently on this router |
| **Events** | Chronological log of provisioning, connection, and authentication events |
| **Logs** | Raw system log entries (useful for network administrators) |
| **Diagnosis** | Runs a live check of heartbeat, SSTP tunnel, API port, and RADIUS registration |
| **Backups** | Downloaded configuration backups |
| **Scheduler** | RouterOS scheduled tasks visible from ALPHACONNECT |
| **Script** | View and download the provisioning `.rsc` script for this router |

---

## Understanding the Health Score

The Health Score is calculated from four signals:

```
Heartbeat signal  (router sends periodic pings)         → 25 pts
SSTP Tunnel       (secure management tunnel status)     → 25 pts
API Reachability  (RouterOS API port responds)          → 25 pts
RADIUS Status     (NAS registered in FreeRADIUS)        → 25 pts
```

A perfect score of **100** means all four are working. If the score drops, open the **Diagnosis** tab to see which signal failed and follow the on-screen guidance.

> [!NOTE]
> In **Simulation Mode**, the health score shows realistic simulated values. All signals appear healthy by default, so you can explore the UI without real hardware.

---

## Refreshing Data

Click the **Refresh** button (circular arrow) in the top-right of the detail page to fetch the latest telemetry. Real routers are polled concurrently every 60 seconds by the **Go RouterOS Fleet Poller** (with authenticated `/api/routers/heartbeat` updates and automatic `unreachable` / `offline` detection when a probe fails), and the router detail page reads the persisted live telemetry without blocking on live socket calls.

---

## Where to Go Next

- [Adding Your First Router](adding-your-first-router.md)
- [Using Simulation Mode for Testing](router-simulation-mode.md)

