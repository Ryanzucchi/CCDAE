package routes

import (
	"encoding/json"
	"io"
	"os"
	"runtime"
	"time"

	"ccdaelib"
	laravel "go.laravel.com"
	"go.laravel.com/config"
	"go.laravel.com/routing"
	"go.laravel.com/web"
)

func API(route *routing.Router, cfg *config.Config) {
	route.Get("/version", version)
	route.Get("/health", health)
	route.Post("/probe", probeBatch)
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

	results, totalMs := ccdaelib.ProbeTargets([]ccdaelib.ProbeTarget{
		{Name: "Martin MVT", URL: martinURL},
		{Name: "TiTiler COG", URL: titilerURL},
	}, 2500*time.Millisecond)

	var mem runtime.MemStats
	runtime.ReadMemStats(&mem)

	return web.JSON(map[string]any{
		"ok":               true,
		"framework":        "laravel-go",
		"core":             "ccdaelib",
		"laravel":          laravel.Version,
		"go_version":       runtime.Version(),
		"alloc_kb":         mem.Alloc / 1024,
		"goroutines":       runtime.NumGoroutine(),
		"total_latency_ms": totalMs,
		"probes":           results,
	})
}

func probeBatch(r *web.Request) *web.Response {
	raw, err := io.ReadAll(io.LimitReader(r.Body, 1<<20))
	if err != nil {
		return web.JSON(map[string]any{"ok": false, "error": err.Error()})
	}
	var targets []ccdaelib.ProbeTarget
	if err := json.Unmarshal(raw, &targets); err != nil {
		return web.JSON(map[string]any{"ok": false, "error": err.Error()})
	}
	results, totalMs := ccdaelib.ProbeTargets(targets, 3*time.Second)
	return web.JSON(map[string]any{
		"ok":               true,
		"framework":        "laravel-go",
		"core":             "ccdaelib",
		"total_latency_ms": totalMs,
		"results":          results,
	})
}
