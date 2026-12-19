package config

import (
	"fmt"
	"os"
	"strconv"
	"time"
)

type Config struct {
	LaravelBaseURL string
	PollerToken    string
	PollInterval   time.Duration
	MaxConcurrency int
	DialTimeout    time.Duration
	ReadTimeout    time.Duration
	HTTPTimeout    time.Duration
}

func Load() (Config, error) {
	cfg := Config{
		LaravelBaseURL: envOr("LARAVEL_BASE_URL", "http://127.0.0.1"),
		PollerToken:    os.Getenv("ROUTEROS_POLLER_TOKEN"),
		PollInterval:   envDurationSeconds("POLL_INTERVAL_SECONDS", 60),
		MaxConcurrency: envInt("MAX_CONCURRENCY", 32),
		DialTimeout:    envDurationSeconds("DIAL_TIMEOUT_SECONDS", 5),
		ReadTimeout:    envDurationSeconds("READ_TIMEOUT_SECONDS", 10),
		HTTPTimeout:    envDurationSeconds("HTTP_TIMEOUT_SECONDS", 10),
	}

	if cfg.PollerToken == "" {
		return Config{}, fmt.Errorf("ROUTEROS_POLLER_TOKEN is required")
	}
	if cfg.MaxConcurrency < 1 {
		cfg.MaxConcurrency = 1
	}
	return cfg, nil
}

func envOr(key, fallback string) string {
	if v := os.Getenv(key); v != "" {
		return v
	}
	return fallback
}

func envInt(key string, fallback int) int {
	v := os.Getenv(key)
	if v == "" {
		return fallback
	}
	n, err := strconv.Atoi(v)
	if err != nil {
		return fallback
	}
	return n
}

func envDurationSeconds(key string, fallback int) time.Duration {
	return time.Duration(envInt(key, fallback)) * time.Second
}
