package main

import (
	"encoding/json"
	"fmt"
	"net/http"
	"os"
	"runtime"
	"sync"
	"time"
)

type ProbeTarget struct {
	Name string `json:"name"`
	URL  string `json:"url"`
}

type ProbeResult struct {
	Name       string  `json:"name"`
	URL        string  `json:"url"`
	Online     bool    `json:"online"`
	StatusCode int     `json:"status_code"`
	LatencyMs  float64 `json:"latency_ms"`
	Error      string  `json:"error,omitempty"`
}

func probeAll(targets []ProbeTarget) []ProbeResult {
	results := make([]ProbeResult, len(targets))
	var wg sync.WaitGroup
	client := &http.Client{Timeout: 2500 * time.Millisecond}

	for i, t := range targets {
		wg.Add(1)
		go func(idx int, target ProbeTarget) {
			defer wg.Done()
			start := time.Now()
			resp, err := client.Get(target.URL)
			elapsed := float64(time.Since(start).Microseconds()) / 1000.0
			if err != nil {
				results[idx] = ProbeResult{
					Name:      target.Name,
					URL:       target.URL,
					Online:    false,
					LatencyMs: elapsed,
					Error:     err.Error(),
				}
				return
			}
			_ = resp.Body.Close()
			results[idx] = ProbeResult{
				Name:       target.Name,
				URL:        target.URL,
				Online:     resp.StatusCode >= 200 && resp.StatusCode < 400,
				StatusCode: resp.StatusCode,
				LatencyMs:  elapsed,
			}
		}(i, t)
	}
	wg.Wait()
	return results
}

func main() {
	if len(os.Args) < 2 {
		fmt.Println(`{"ok":false,"error":"Subcomandos: stats | health-probe <json>"}`)
		os.Exit(1)
	}

	var mem runtime.MemStats
	runtime.ReadMemStats(&mem)

	switch os.Args[1] {
	case "stats":
		out, _ := json.Marshal(map[string]any{
			"ok":         true,
			"engine":     "go",
			"name":       "ccdae-ops",
			"go_version": runtime.Version(),
			"goroutines": runtime.NumGoroutine(),
			"alloc_kb":   mem.Alloc / 1024,
		})
		fmt.Println(string(out))
	case "health-probe":
		if len(os.Args) < 3 {
			fmt.Println(`{"ok":false,"error":"Falta JSON de targets"}`)
			os.Exit(1)
		}
		var targets []ProbeTarget
		if err := json.Unmarshal([]byte(os.Args[2]), &targets); err != nil {
			fmt.Printf(`{"ok":false,"error":%q}`+"\n", err.Error())
			os.Exit(1)
		}
		start := time.Now()
		results := probeAll(targets)
		runtime.ReadMemStats(&mem)
		out, _ := json.Marshal(map[string]any{
			"ok":               true,
			"engine":           "go",
			"go_version":       runtime.Version(),
			"total_latency_ms": float64(time.Since(start).Microseconds()) / 1000.0,
			"alloc_kb":         mem.Alloc / 1024,
			"results":          results,
		})
		fmt.Println(string(out))
	default:
		fmt.Println(`{"ok":false,"error":"Subcomando desconhecido"}`)
		os.Exit(1)
	}
}
