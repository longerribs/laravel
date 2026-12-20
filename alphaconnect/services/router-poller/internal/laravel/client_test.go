package laravel

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"
	"time"
)

func TestFetchTargetsAndPostHeartbeat(t *testing.T) {
	var gotAuth string
	var gotHeartbeat HeartbeatPayload

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gotAuth = r.Header.Get("Authorization")
		switch r.URL.Path {
		case "/api/internal/routers/poll-targets":
			_ = json.NewEncoder(w).Encode(map[string]any{
				"targets": []Target{{ID: 42, Host: "10.16.6.2", Port: 8729, SSL: true, Username: "api", Password: "secret"}},
			})
		case "/api/routers/heartbeat":
			_ = json.NewDecoder(r.Body).Decode(&gotHeartbeat)
			_ = json.NewEncoder(w).Encode(map[string]any{"success": true})
		default:
			w.WriteHeader(http.StatusNotFound)
		}
	}))
	defer srv.Close()

	c := NewClient(srv.URL, "test-token", 2*time.Second)
	targets, err := c.FetchTargets(context.Background())
	if err != nil {
		t.Fatalf("FetchTargets error: %v", err)
	}
	if len(targets) != 1 || targets[0].ID != 42 {
		t.Fatalf("unexpected targets: %+v", targets)
	}
	if gotAuth != "Bearer test-token" {
		t.Fatalf("expected Bearer test-token, got %q", gotAuth)
	}

	err = c.PostHeartbeat(context.Background(), HeartbeatPayload{RouterID: 42, ProbeStatus: "ok", CPULoad: 12})
	if err != nil {
		t.Fatalf("PostHeartbeat error: %v", err)
	}
	if gotHeartbeat.RouterID != 42 || gotHeartbeat.CPULoad != 12 {
		t.Fatalf("unexpected heartbeat payload: %+v", gotHeartbeat)
	}
}

func TestPartialHeartbeatCountsRemainOptional(t *testing.T) {
	payload := HeartbeatPayload{
		RouterID:           42,
		ProbeStatus:        "ok",
		ActivePPPoEAvail:   boolPointer(false),
		ActiveHotspotAvail: boolPointer(false),
	}
	body, err := json.Marshal(payload)
	if err != nil {
		t.Fatalf("Marshal() error = %v", err)
	}
	var decoded map[string]any
	if err := json.Unmarshal(body, &decoded); err != nil {
		t.Fatalf("Unmarshal() error = %v", err)
	}
	if _, ok := decoded["active_pppoe"]; ok {
		t.Fatal("unavailable PPPoE count should be omitted")
	}
	if decoded["active_pppoe_available"] != false {
		t.Fatalf("unexpected PPPoE availability: %v", decoded["active_pppoe_available"])
	}
}

func TestPostHeartbeatDoesNotRetryAfterCancellation(t *testing.T) {
	requests := 0
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requests++
		<-r.Context().Done()
	}))
	defer srv.Close()

	ctx, cancel := context.WithCancel(context.Background())
	cancel()
	c := NewClient(srv.URL, "test-token", 2*time.Second)
	err := c.PostHeartbeat(ctx, HeartbeatPayload{RouterID: 42, ProbeStatus: "ok"})
	if err == nil {
		t.Fatal("PostHeartbeat() should fail for a canceled context")
	}
	if requests != 0 {
		t.Fatalf("canceled request should not be sent; requests=%d", requests)
	}
}

func boolPointer(value bool) *bool { return &value }
