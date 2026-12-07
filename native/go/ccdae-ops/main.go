package main

import (
	"encoding/json"
	"fmt"
	"os"
	"runtime"
	"time"

	"ccdaelib"
)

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
			"core":       "ccdaelib",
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
		var targets []ccdaelib.ProbeTarget
		if err := json.Unmarshal([]byte(os.Args[2]), &targets); err != nil {
			fmt.Printf(`{"ok":false,"error":%q}`+"\n", err.Error())
			os.Exit(1)
		}
		results, totalMs := ccdaelib.ProbeTargets(targets, 2500*time.Millisecond)
		runtime.ReadMemStats(&mem)
		out, _ := json.Marshal(map[string]any{
			"ok":               true,
			"engine":           "go",
			"core":             "ccdaelib",
			"go_version":       runtime.Version(),
			"total_latency_ms": totalMs,
			"alloc_kb":         mem.Alloc / 1024,
			"results":          results,
		})
		fmt.Println(string(out))
	default:
		fmt.Println(`{"ok":false,"error":"Subcomando desconhecido"}`)
		os.Exit(1)
	}
}
