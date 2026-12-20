package routeros

import (
	"context"
	"crypto/tls"
	"fmt"
	"net"
	"strconv"
	"strings"
	"time"

	"alphaconnect/router-poller/internal/laravel"
	ros "github.com/go-routeros/routeros/v3"
)

func ProbeTarget(ctx context.Context, t laravel.Target, dialTimeout, readTimeout time.Duration) laravel.HeartbeatPayload {
	addr := net.JoinHostPort(t.Host, strconv.Itoa(t.Port))
	dialCtx, cancelDial := context.WithTimeout(ctx, dialTimeout)
	defer cancelDial()
	probeCtx, cancelProbe := context.WithTimeout(ctx, readTimeout)
	defer cancelProbe()

	var client *ros.Client
	var err error

	if t.SSL {
		tlsCfg := &tls.Config{
			InsecureSkipVerify: !t.SSLVerify,
		}
		client, err = ros.DialTLSContext(dialCtx, addr, t.Username, t.Password, tlsCfg)
	} else {
		client, err = ros.DialContext(dialCtx, addr, t.Username, t.Password)
	}

	if err != nil {
		status := "unreachable"
		if strings.Contains(strings.ToLower(err.Error()), "cannot log in") || strings.Contains(strings.ToLower(err.Error()), "invalid user name") {
			status = "auth_failed"
		}
		return laravel.HeartbeatPayload{
			RouterID:    t.ID,
			ProbeStatus: status,
			Error:       err.Error(),
		}
	}
	defer client.Close()

	resReply, err := client.RunContext(probeCtx, "/system/resource/print")
	if err != nil {
		return laravel.HeartbeatPayload{
			RouterID:    t.ID,
			ProbeStatus: "unreachable",
			Error:       fmt.Sprintf("resource print failed: %v", err),
		}
	}

	payload := laravel.HeartbeatPayload{
		RouterID:    t.ID,
		ProbeStatus: "ok",
	}

	if len(resReply.Re) > 0 {
		m := resReply.Re[0].Map
		payload.CPULoad = parseInt(m["cpu-load"])
		payload.FreeMemory = parseInt64(m["free-memory"])
		payload.TotalMemory = parseInt64(m["total-memory"])
		payload.Uptime = m["uptime"]
	}

	if pppReply, err := client.RunContext(probeCtx, "/ppp/active/print", "=count-only="); err == nil {
		if count, ok := parseCount(pppReply); ok {
			payload.ActivePPPoE = intPtr(count)
			payload.ActivePPPoEAvail = boolPtr(true)
		} else {
			payload.ActivePPPoEAvail = boolPtr(false)
		}
	} else {
		payload.ActivePPPoEAvail = boolPtr(false)
	}
	if hsReply, err := client.RunContext(probeCtx, "/ip/hotspot/active/print", "=count-only="); err == nil {
		if count, ok := parseCount(hsReply); ok {
			payload.ActiveHotspot = intPtr(count)
			payload.ActiveHotspotAvail = boolPtr(true)
		} else {
			payload.ActiveHotspotAvail = boolPtr(false)
		}
	} else {
		payload.ActiveHotspotAvail = boolPtr(false)
	}

	return payload
}

func parseInt(s string) int {
	n, _ := strconv.Atoi(strings.TrimSpace(s))
	return n
}

func parseInt64(s string) int64 {
	n, _ := strconv.ParseInt(strings.TrimSpace(s), 10, 64)
	return n
}

func parseCount(r *ros.Reply) (int, bool) {
	if r == nil || r.Done == nil {
		return 0, false
	}
	value, ok := r.Done.Map["ret"]
	if !ok {
		return 0, false
	}
	count, err := strconv.Atoi(strings.TrimSpace(value))
	if err != nil || count < 0 {
		return 0, false
	}
	return count, true
}

func intPtr(value int) *int    { return &value }
func boolPtr(value bool) *bool { return &value }
