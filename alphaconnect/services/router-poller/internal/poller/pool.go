package poller

import (
	"context"
	"log/slog"
	"sync"
	"time"

	"alphaconnect/router-poller/internal/config"
	"alphaconnect/router-poller/internal/laravel"
	"alphaconnect/router-poller/internal/routeros"
)

func RunOnce(ctx context.Context, cfg config.Config, client *laravel.Client, log *slog.Logger) {
	targets, err := client.FetchTargets(ctx)
	if err != nil {
		if ctx.Err() == nil {
			log.Error("failed to fetch poll targets", "err", err)
		}
		return
	}
	if ctx.Err() != nil {
		return
	}
	if len(targets) == 0 {
		log.Info("no active non-simulated routers to poll")
		return
	}

	jobs := make(chan laravel.Target, len(targets))
	for _, t := range targets {
		jobs <- t
	}
	close(jobs)

	workers := cfg.MaxConcurrency
	if len(targets) < workers {
		workers = len(targets)
	}

	var wg sync.WaitGroup
	for i := 0; i < workers; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			for t := range jobs {
				if ctx.Err() != nil {
					return
				}
				payload := routeros.ProbeTarget(ctx, t, cfg.DialTimeout, cfg.ReadTimeout)
				if ctx.Err() != nil {
					return
				}
				postCtx, cancel := context.WithTimeout(ctx, cfg.HTTPTimeout)
				if err := client.PostHeartbeat(postCtx, payload); err != nil {
					if ctx.Err() == nil {
						log.Warn("failed to post heartbeat", "router_id", t.ID, "err", err)
					}
				}
				cancel()
			}
		}()
	}
	wg.Wait()
	if ctx.Err() != nil {
		return
	}
	log.Info("poll cycle complete", "targets", len(targets), "workers", workers)
}

func RunLoop(ctx context.Context, cfg config.Config, client *laravel.Client, log *slog.Logger) {
	RunOnce(ctx, cfg, client, log)
	ticker := time.NewTicker(cfg.PollInterval)
	defer ticker.Stop()

	for {
		select {
		case <-ctx.Done():
			log.Info("shutting down poller")
			return
		case <-ticker.C:
			RunOnce(ctx, cfg, client, log)
		}
	}
}
