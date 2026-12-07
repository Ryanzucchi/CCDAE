package ccdaelib

import (
	"net/http"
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

// ProbeTargets executa checagens HTTP concorrentes via goroutines com baixo consumo de RAM.
func ProbeTargets(targets []ProbeTarget, timeout time.Duration) ([]ProbeResult, float64) {
	if timeout <= 0 {
		timeout = 2500 * time.Millisecond
	}
	results := make([]ProbeResult, len(targets))
	var wg sync.WaitGroup
	client := &http.Client{Timeout: timeout}
	totalStart := time.Now()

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
	totalMs := float64(time.Since(totalStart).Microseconds()) / 1000.0
	return results, totalMs
}
