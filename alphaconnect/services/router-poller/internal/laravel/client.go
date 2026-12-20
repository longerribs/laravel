package laravel

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"strings"
	"time"
)

type Target struct {
	ID        int64  `json:"id"`
	Host      string `json:"host"`
	Port      int    `json:"port"`
	SSL       bool   `json:"ssl"`
	Username  string `json:"username"`
	Password  string `json:"password"`
	SSLVerify bool   `json:"ssl_verify"`
}

type HeartbeatPayload struct {
	RouterID           int64   `json:"router_id"`
	ProbeStatus        string  `json:"probe_status"`
	CPULoad            int     `json:"cpu_load,omitempty"`
	FreeMemory         int64   `json:"free_memory,omitempty"`
	TotalMemory        int64   `json:"total_memory,omitempty"`
	ActivePPPoE        *int    `json:"active_pppoe,omitempty"`
	ActivePPPoEAvail   *bool   `json:"active_pppoe_available,omitempty"`
	ActiveHotspot      *int    `json:"active_hotspot,omitempty"`
	ActiveHotspotAvail *bool   `json:"active_hotspot_available,omitempty"`
	Uptime             string  `json:"uptime,omitempty"`
	DownMbps           float64 `json:"down_mbps,omitempty"`
	UpMbps             float64 `json:"up_mbps,omitempty"`
	Error              string  `json:"error,omitempty"`
}

type Client struct {
	baseURL    string
	token      string
	httpClient *http.Client
}

func NewClient(baseURL, token string, timeout time.Duration) *Client {
	return &Client{
		baseURL: strings.TrimRight(baseURL, "/"),
		token:   token,
		httpClient: &http.Client{
			Timeout: timeout,
		},
	}
}

func (c *Client) FetchTargets(ctx context.Context) ([]Target, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, c.baseURL+"/api/internal/routers/poll-targets", nil)
	if err != nil {
		return nil, err
	}
	req.Header.Set("Authorization", "Bearer "+c.token)
	req.Header.Set("Accept", "application/json")

	resp, err := c.httpClient.Do(req)
	if err != nil {
		return nil, err
	}
	defer resp.Body.Close()

	if resp.StatusCode != http.StatusOK {
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 512))
		return nil, fmt.Errorf("poll-targets returned %d: %s", resp.StatusCode, string(body))
	}

	var parsed struct {
		Targets []Target `json:"targets"`
	}
	if err := json.NewDecoder(resp.Body).Decode(&parsed); err != nil {
		return nil, err
	}
	return parsed.Targets, nil
}

func (c *Client) PostHeartbeat(ctx context.Context, payload HeartbeatPayload) error {
	body, err := json.Marshal(payload)
	if err != nil {
		return err
	}

	var lastErr error
	for attempt := 0; attempt < 2; attempt++ {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.baseURL+"/api/routers/heartbeat", bytes.NewReader(body))
		if err != nil {
			return err
		}
		req.Header.Set("Authorization", "Bearer "+c.token)
		req.Header.Set("Content-Type", "application/json")
		req.Header.Set("Accept", "application/json")

		resp, err := c.httpClient.Do(req)
		if err != nil {
			if ctx.Err() != nil {
				return ctx.Err()
			}
			lastErr = err
			continue
		}
		resp.Body.Close()

		if resp.StatusCode >= 200 && resp.StatusCode < 300 {
			return nil
		}
		lastErr = fmt.Errorf("heartbeat returned status %d", resp.StatusCode)
		if resp.StatusCode < 500 {
			return lastErr
		}
	}
	return lastErr
}
