# Adding Your First Router (MikroTik)

This guide walks you through adding a MikroTik router to ALPHACONNECT for the first time. You do not need a physical device to complete this — ALPHACONNECT includes a **simulation mode** that lets you test everything with a virtual router.

## What is a Router in ALPHACONNECT?

Every subscriber who connects to your network goes through a router. ALPHACONNECT registers your MikroTik router so it can:

- Authenticate subscribers (hotspot sign-in and PPPoE login)
- Track live sessions and data usage
- Apply billing and package rules automatically via RADIUS

Routers you add here appear in **Routers & NAS** and are linked to your subscriber and package setup.

---

## Before You Start

Gather the following if you are adding a **real** physical router:

| Detail | Where to find it |
|---|---|
| Router name or label | Your own naming convention (e.g. "Main Office") |
| MikroTik model | On the device label (e.g. `RB951Ui-2HnD`) |
| RouterOS version | Winbox → System → Routerboard |
| Management IP | Winbox → IP → Addresses |
| API username & password | Winbox → Tools → API (or ask your network admin) |

If you do not have a router yet, leave **Simulation Mode** on (it is the default). You can still build and test your full setup.

> [!NOTE]
> Real (non-simulated) routers are polled concurrently by the **Go RouterOS Fleet Poller** (`services/router-poller`) over the SSTP management tunnel (`8728`/`8729`), while RouterOS `.rsc` provisioning scripts also configure an authenticated 2-minute heartbeat fallback.

---

## Step-by-Step: Add Router Wizard

Open **Routers & NAS** from the sidebar and click **+ Add Router**. The wizard has six steps.

### Step 1 — Identification

| Field | What to enter |
|---|---|
| **Router Name** | A short, memorable label shown on cards and reports (e.g. "Office Main") |
| **Identity** | The MikroTik system identity (e.g. `alpha1`). Leave blank if unknown. |
| **Location** | Descriptive location for your records (e.g. "Server Room, 2nd Floor") |
| **Model Preset** | Pick your hardware from the list. Interface ports are pre-mapped automatically. |
| **RouterOS Version** | Enter the version on your device (e.g. `7.15.2`). |

> [!TIP]
> Picking the right **Model Preset** saves time — the wizard pre-fills the correct number of network ports and default roles so you do not have to configure each one manually.

---

### Step 2 — Service Type

Choose what services this router will handle:

| Option | Use when |
|---|---|
| **Hotspot only** | Subscribers connect to a captive-portal Wi-Fi sign-in page |
| **PPPoE only** | Subscribers connect with a username and password on a dedicated broadband line |
| **Hotspot + PPPoE** | Your router handles both types of subscriber |

> [!NOTE]
> You can change this later, but it determines how your interface ports are grouped in the next step.

---

### Step 3 — Interface & Bridge Mapping

This step shows the physical ports on your MikroTik (e.g. `ether1` through `ether5`). Each port is assigned a **role**:

| Role | Purpose |
|---|---|
| **WAN** | The port that connects to the internet. Only one port should be WAN. |
| **Hotspot LAN** | Ports bridged together for hotspot subscribers |
| **PPPoE** | Port dedicated to PPPoE broadband subscribers |
| **Reserved** | Inactive or spare port |

The wizard pre-assigns roles based on your model preset. Review them and adjust if your physical cabling is different.

> [!IMPORTANT]
> Never put your WAN port into a LAN bridge. The wizard blocks this, but confirm your cabling matches what is shown here before saving.

---

### Step 4 — Hotspot Configuration

Shown only if you selected Hotspot or Hotspot + PPPoE.

| Field | Recommended default | Notes |
|---|---|---|
| **Server Name** | `alphaconnect-hotspot` | Must match what is set in Winbox → IP → Hotspot |
| **IP Pool** | `10.5.50.2–10.5.50.254` | Range of IPs given to hotspot clients |
| **Interim Interval** | `5m` | How often the router sends RADIUS accounting updates |

---

### Step 5 — PPPoE Configuration

Shown only if you selected PPPoE or Hotspot + PPPoE.

| Field | Recommended default | Notes |
|---|---|---|
| **Service Name** | `alphaconnect-pppoe` | Must match the PPPoE server in Winbox |
| **Local IP** | `10.0.0.1` | The router's IP seen by PPPoE clients |
| **Remote Pool** | `10.0.1.2–10.0.1.254` | IPs handed out to PPPoE clients |
| **MTU** | `1480` | Standard for PPPoE; reduces fragmentation |

---

### Step 6 — NAS / RADIUS & Script

This is the final step. ALPHACONNECT generates everything needed to connect your router.

**What you receive:**

- A unique **RADIUS shared secret** (auto-generated, stored encrypted)
- An **SSTP tunnel IP** for secure remote management
- A set of **RouterOS CLI commands** you can copy and paste into Winbox Terminal
- A downloadable **`.rsc` script** you can run on the router in one step

**To apply the config on a real router:**

1. Open Winbox and connect to your MikroTik.
2. Open **New Terminal**.
3. Paste the CLI commands shown in the wizard, or upload and run the `.rsc` script via **Files → Run Script**.
4. ALPHACONNECT will detect the router's first heartbeat and mark it **Online**.

> [!NOTE]
> In **Simulation Mode** no script needs to be run. The router appears Online automatically and you can explore every feature — telemetry, users, events — with realistic simulated data.

---

## After Adding the Router

Once your router is registered, it appears on the **Routers & NAS** page as a card showing:

- Real-time CPU, memory, and uptime
- Number of live sessions (hotspot and PPPoE)
- Status badges: **Hotspot**, **PPPoE**, **Online/Offline**

Click **Open Router →** on the card to view the full detail page with live telemetry, events, CLI commands, and diagnosis tools.

---

## Troubleshooting

| Problem | What to try |
|---|---|
| Router shows **Offline** after adding | Confirm the router ran the provisioning script and can reach ALPHACONNECT over the network |
| Wrong number of ports shown | Go back to Step 1 and select the correct Model Preset |
| RADIUS authentication failing | Check that the shared secret in Winbox → RADIUS matches what Step 6 generated |
| Cannot see the router card | Make sure you are signed in to the correct workspace |

For network-level problems, contact your network administrator. Do not guess at network settings on a live router.

---

## Where to Go Next

- [Understanding Router Health & Telemetry](router-health-and-telemetry.md)
- [Connecting a Subscriber to a Router](../01-guides/getting-started.md)
- [Using Simulation Mode for Testing](router-simulation-mode.md)

