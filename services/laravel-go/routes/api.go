package routes

import (
	"net/http"
	"os"
	"runtime"
	"sync"
	"time"

	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/routing"
	"go.laravel.com/web"
)

type probeTarget struct {
	Name string
	URL  string
}

type probeResult struct {
	Name       string  `json:"name"`
	URL        string  `json:"url"`
	Online     bool    `json:"online"`
	StatusCode int     `json:"status_code"`
	LatencyMs  float64 `json:"latency_ms"`
}

func API(route *routing.Router, cfg *config.Config) {
	route.Get("/version", version)
	route.Get("/health", health)
}

func version(*web.Request) *web.Response {
	return web.JSON(map[string]string{"laravel": laravel.Version})
}

func health(*web.Request) *web.Response {
	martinURL := os.Getenv("MARTIN_CATALOG_URL")
	if martinURL == "" {
		martinURL = "http://martin:3000/catalog"
	}
	titilerURL := os.Getenv("TITILER_HEALTH_URL")
	if titilerURL == "" {
		titilerURL = "http://titiler:8080/healthz"
	}

	targets := []probeTarget{
		{Name: "Martin MVT", URL: martinURL},
		{Name: "TiTiler COG", URL: titilerURL},
	}

	results := make([]probeResult, len(targets))
	var wg sync.WaitGroup
	client := &http.Client{Timeout: 2 * time.Second}

	for i, t := range targets {
		wg.Add(1)
		go func(idx int, target probeTarget) {
			defer wg.Done()
			start := time.Now()
			resp, err := client.Get(target.URL)
			elapsed := float64(time.Since(start).Microseconds()) / 1000.0
			if err != nil {
				results[idx] = probeResult{Name: target.Name, URL: target.URL, Online: false, LatencyMs: elapsed}
				return
			}
			_ = resp.Body.Close()
			results[idx] = probeResult{
				Name:       target.Name,
				URL:        target.URL,
				Online:     resp.StatusCode >= 200 && resp.StatusCode < 400,
				StatusCode: resp.StatusCode,
				LatencyMs:  elapsed,
			}
		}(i, t)
	}
	wg.Wait()

	var mem runtime.MemStats
	runtime.ReadMemStats(&mem)

	return web.JSON(map[string]any{
		"ok":         true,
		"framework":  "laravel-go",
		"laravel":    laravel.Version,
		"go_version": runtime.Version(),
		"alloc_kb":   mem.Alloc / 1024,
		"goroutines": runtime.NumGoroutine(),
		"probes":     results,
	})
}
