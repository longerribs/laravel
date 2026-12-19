package main

import (
	"context"
	"log/slog"
	"os"
	"os/signal"
	"syscall"

	"alphaconnect/router-poller/internal/config"
	"alphaconnect/router-poller/internal/laravel"
	"alphaconnect/router-poller/internal/poller"
)

func main() {
	log := slog.New(slog.NewJSONHandler(os.Stdout, &slog.HandlerOptions{Level: slog.LevelInfo}))

	cfg, err := config.Load()
	if err != nil {
		log.Error("configuration error", "err", err)
		os.Exit(1)
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	client := laravel.NewClient(cfg.LaravelBaseURL, cfg.PollerToken, cfg.HTTPTimeout)
	log.Info("starting alphaconnect router poller",
		"base_url", cfg.LaravelBaseURL,
		"interval", cfg.PollInterval.String(),
		"max_concurrency", cfg.MaxConcurrency,
	)

	poller.RunLoop(ctx, cfg, client, log)
}
