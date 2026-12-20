package config

import (
	"os"
	"testing"
)

func TestLoadProcessEnvironmentOverridesFallback(t *testing.T) {
	t.Setenv("POLLER_ENV_FILE", "missing-service-poller.env")
	t.Setenv("ROUTEROS_POLLER_TOKEN", "process-token")
	t.Setenv("POLL_INTERVAL_SECONDS", "15")
	t.Setenv("MAX_CONCURRENCY", "3")
	t.Setenv("DIAL_TIMEOUT_SECONDS", "2")
	t.Setenv("READ_TIMEOUT_SECONDS", "4")
	t.Setenv("HTTP_TIMEOUT_SECONDS", "5")
	t.Setenv("LARAVEL_BASE_URL", "https://poller.example")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("Load() error = %v", err)
	}
	if cfg.PollerToken != "process-token" || cfg.PollInterval.String() != "15s" || cfg.MaxConcurrency != 3 {
		t.Fatalf("unexpected config: %+v", cfg)
	}
}

func TestLoadRejectsInvalidPositiveSettings(t *testing.T) {
	t.Setenv("POLLER_ENV_FILE", "missing-service-poller.env")
	t.Setenv("ROUTEROS_POLLER_TOKEN", "token")
	t.Setenv("POLL_INTERVAL_SECONDS", "0")

	if _, err := Load(); err == nil {
		t.Fatal("Load() should reject a zero poll interval")
	}
}

func TestReadEnvFile(t *testing.T) {
	values, err := readEnvFile("testdata/poller.env")
	if err != nil {
		t.Fatalf("readEnvFile() error = %v", err)
	}
	if values["ROUTEROS_POLLER_TOKEN"] != "env-token" || values["POLL_INTERVAL_SECONDS"] != "20" {
		t.Fatalf("unexpected env values: %+v", values)
	}
}

func TestLoadProcessEnvironmentEmptyValueOverridesEnvFile(t *testing.T) {
	t.Setenv("POLLER_ENV_FILE", "testdata/poller.env")
	t.Setenv("POLL_INTERVAL_SECONDS", "")

	if _, err := Load(); err == nil {
		t.Fatal("Load() should reject an explicitly empty process environment value")
	}
}

func TestLoadRejectsInvalidBaseURL(t *testing.T) {
	t.Setenv("POLLER_ENV_FILE", "missing-service-poller.env")
	t.Setenv("ROUTEROS_POLLER_TOKEN", "token")
	t.Setenv("LARAVEL_BASE_URL", "ftp://poller.example")

	if _, err := Load(); err == nil {
		t.Fatal("Load() should reject a non-http base URL")
	}
}

func TestDurationSecondsRejectsOverflow(t *testing.T) {
	if _, err := durationSeconds("9223372036854775807", "POLL_INTERVAL_SECONDS"); err == nil {
		t.Fatal("durationSeconds() should reject a duration that overflows time.Duration")
	}
}

func TestLoadUnsetProcessVariableUsesEnvFile(t *testing.T) {
	old, existed := os.LookupEnv("POLL_INTERVAL_SECONDS")
	if err := os.Unsetenv("POLL_INTERVAL_SECONDS"); err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() {
		if existed {
			_ = os.Setenv("POLL_INTERVAL_SECONDS", old)
		} else {
			_ = os.Unsetenv("POLL_INTERVAL_SECONDS")
		}
	})
	t.Setenv("POLLER_ENV_FILE", "testdata/poller.env")
	t.Setenv("ROUTEROS_POLLER_TOKEN", "process-token")

	cfg, err := Load()
	if err != nil {
		t.Fatalf("Load() error = %v", err)
	}
	if cfg.PollInterval.String() != "20s" {
		t.Fatalf("PollInterval = %v, want 20s", cfg.PollInterval)
	}
}
