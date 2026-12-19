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
	probeCtx, cancel := context.WithTimeout(ctx, dialTimeout+readTimeout)
	defer cancel()

	var client *ros.Client
	var err error

	if t.SSL {
		tlsCfg := &tls.Config{
			InsecureSkipVerify: !t.SSLVerify,
		}
		client, err = ros.DialTLSTimeout(addr, t.Username, t.Password, tlsCfg, dialTimeout)
	} else {
		client, err = ros.DialTimeout(addr, t.Username, t.Password, dialTimeout)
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
		payload.ActivePPPoE = parseCount(pppReply)
	}
	if hsReply, err := client.RunContext(probeCtx, "/ip/hotspot/active/print", "=count-only="); err == nil {
		payload.ActiveHotspot = parseCount(hsReply)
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

func parseCount(r *ros.Reply) int {
	if r == nil || r.Done == nil {
		return 0
	}
	return parseInt(r.Done.Map["ret"])
}
