# Using Simulation Mode

ALPHACONNECT includes a built-in **Virtual Router Lab** that lets you build, test, and explore every router feature without owning or connecting to physical MikroTik hardware.

This is useful for:

- Learning the system before you deploy real routers
- Demonstrating features to your team or a client
- Testing onboarding scripts and configurations in a safe sandbox
- Running the full setup procedure in a development or staging environment

---

## What Simulation Mode Does

When a router is in Simulation Mode, ALPHACONNECT replaces the connection to real RouterOS hardware with a software simulation that:

- Returns realistic RouterOS v7 data (CPU load, memory, uptime, interfaces, sessions)
- Responds to provisioning commands without making any real network calls
- Mimics hotspot and PPPoE session activity so your dashboards and reports look real
- Allows you to trigger diagnostic actions (heartbeat, disconnect, load spike) from within the app

Your other data — subscribers, packages, billing — works exactly the same way.

---

## Enabling Simulation Mode

When you use the **Add Router** wizard, the **Simulation Mode** toggle on Step 1 is **on by default**.

Leave it on if:
- You do not have physical hardware yet
- You are setting up a test or demo workspace
- Your router is not yet physically connected to the network

Turn it off when:
- You are adding a router you want to manage live
- You have completed your test and are ready to provision real hardware

> [!NOTE]
> You can change the simulation setting later by editing the router from its detail page → **Actions → Edit**. Simulated routers (`is_simulated = true`) are automatically excluded from live Go fleet polling (`GET /api/internal/routers/poll-targets`).

---

## What You Can Test in Simulation Mode

| Feature | Works in Simulation? |
|---|---|
| Router card with live metrics | ✅ Yes |
| CPU / memory / uptime telemetry | ✅ Yes (realistic simulated values) |
| Hotspot and PPPoE session counts | ✅ Yes |
| Provisioning script generation | ✅ Yes |
| Health score and status badges | ✅ Yes |
| Events and audit log | ✅ Yes |
| Diagnosis tab | ✅ Yes (simulated pass) |
| Actual subscriber authentication | ❌ No — requires a real router connected to FreeRADIUS |
| Real-time billing triggers | ❌ No — requires live session accounting |

---

## Hardware Lab Mode Actions

On the router detail page, when simulation is active, a **Hardware Lab Mode** badge appears. Use the action dropdown to trigger test events:

| Action | What it simulates |
|---|---|
| **Simulate Heartbeat Ping** | Sends a heartbeat as if the real router checked in |
| **Simulate Disconnection** | Marks the router offline and fires a disconnect event |
| **Simulate Load Spike** | Temporarily raises CPU and memory readings to test alert behaviour |

These actions let you verify that your team's monitoring and response workflows are set up correctly before you go live.

---

## Moving from Simulation to a Real Router

When you are ready to connect real hardware:

1. Open the router's detail page.
2. Go to **Actions → Edit**.
3. Turn off **Simulation Mode** and enter the real management IP, API credentials, and RADIUS secret.
4. Click **Save**.
5. Go to **Script** tab → download the `.rsc` file and run it on the router in Winbox.
6. ALPHACONNECT will detect the first real heartbeat and update the router status to **Online**.

> [!IMPORTANT]
> Make sure your real router's management IP is reachable from the ALPHACONNECT server before switching off simulation. If it is not reachable, the router will show **Offline** immediately after saving.

---

## Where to Go Next

- [Adding Your First Router](adding-your-first-router.md)
- [Router Health & Telemetry](router-health-and-telemetry.md)

