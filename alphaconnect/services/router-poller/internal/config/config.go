package config

import (
	"bufio"
	"fmt"
	"math"
	"net/url"
	"os"
	"path/filepath"
	"strconv"
	"strings"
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
	values := map[string]string{}
	envFile, envFileSet := os.LookupEnv("POLLER_ENV_FILE")
	if !envFileSet || envFile == "" {
		envFile = defaultEnvFile()
	}
	if envFile != "" {
		fileValues, err := readEnvFile(envFile)
		if err != nil && !os.IsNotExist(err) {
			return Config{}, fmt.Errorf("read env file %s: %w", envFile, err)
		}
		values = fileValues
	}

	get := func(key, fallback string) string {
		if value, ok := os.LookupEnv(key); ok {
			return value
		}
		if value, ok := values[key]; ok {
			return value
		}
		return fallback
	}

	cfg := Config{
		LaravelBaseURL: get("LARAVEL_BASE_URL", "http://127.0.0.1"),
		PollerToken:    get("ROUTEROS_POLLER_TOKEN", ""),
	}
	if err := validateBaseURL(cfg.LaravelBaseURL); err != nil {
		return Config{}, err
	}
	var err error
	if cfg.PollInterval, err = durationSeconds(get("POLL_INTERVAL_SECONDS", "60"), "POLL_INTERVAL_SECONDS"); err != nil {
		return Config{}, err
	}
	if cfg.DialTimeout, err = durationSeconds(get("DIAL_TIMEOUT_SECONDS", "5"), "DIAL_TIMEOUT_SECONDS"); err != nil {
		return Config{}, err
	}
	if cfg.ReadTimeout, err = durationSeconds(get("READ_TIMEOUT_SECONDS", "10"), "READ_TIMEOUT_SECONDS"); err != nil {
		return Config{}, err
	}
	if cfg.HTTPTimeout, err = durationSeconds(get("HTTP_TIMEOUT_SECONDS", "10"), "HTTP_TIMEOUT_SECONDS"); err != nil {
		return Config{}, err
	}
	if cfg.MaxConcurrency, err = positiveInt(get("MAX_CONCURRENCY", "32"), "MAX_CONCURRENCY"); err != nil {
		return Config{}, err
	}
	if strings.TrimSpace(cfg.PollerToken) == "" {
		return Config{}, fmt.Errorf("ROUTEROS_POLLER_TOKEN is required")
	}
	return cfg, nil
}

func defaultEnvFile() string {
	cwd, err := os.Getwd()
	if err != nil {
		return ""
	}
	if filepath.Base(cwd) == "router-poller" {
		path := filepath.Join(cwd, ".env")
		if _, err := os.Stat(path); err == nil {
			return path
		}
		return ""
	}
	for _, candidate := range []string{
		filepath.Join(cwd, "services", "router-poller", ".env"),
		filepath.Join(cwd, "alphaconnect", "services", "router-poller", ".env"),
	} {
		if _, err := os.Stat(candidate); err == nil {
			return candidate
		}
	}
	return ""
}

func readEnvFile(path string) (map[string]string, error) {
	file, err := os.Open(path)
	if err != nil {
		return nil, err
	}
	defer file.Close()

	values := map[string]string{}
	scanner := bufio.NewScanner(file)
	for scanner.Scan() {
		line := strings.TrimSpace(scanner.Text())
		if line == "" || strings.HasPrefix(line, "#") {
			continue
		}
		line = strings.TrimPrefix(line, "export ")
		key, value, ok := strings.Cut(line, "=")
		if !ok {
			continue
		}
		key = strings.TrimSpace(key)
		value = strings.TrimSpace(value)
		if len(value) >= 2 && ((value[0] == '"' && value[len(value)-1] == '"') || (value[0] == '\'' && value[len(value)-1] == '\'')) {
			value = value[1 : len(value)-1]
		}
		if key != "" {
			values[key] = value
		}
	}
	return values, scanner.Err()
}

func positiveInt(value, key string) (int, error) {
	n, err := strconv.Atoi(strings.TrimSpace(value))
	if err != nil || n <= 0 {
		return 0, fmt.Errorf("%s must be a positive integer", key)
	}
	return n, nil
}

func durationSeconds(value, key string) (time.Duration, error) {
	n, err := strconv.ParseInt(strings.TrimSpace(value), 10, 64)
	if err != nil || n <= 0 {
		return 0, fmt.Errorf("%s must be a positive integer", key)
	}
	maxSeconds := int64(math.MaxInt64 / int64(time.Second))
	if n > maxSeconds {
		return 0, fmt.Errorf("%s is too large", key)
	}
	return time.Duration(n) * time.Second, nil
}

func validateBaseURL(value string) error {
	parsed, err := url.Parse(strings.TrimSpace(value))
	if err != nil || parsed.Scheme == "" || parsed.Host == "" || (parsed.Scheme != "http" && parsed.Scheme != "https") ||
		parsed.User != nil || parsed.RawQuery != "" || parsed.Fragment != "" {
		return fmt.Errorf("LARAVEL_BASE_URL must be an absolute http(s) URL")
	}
	return nil
}
