package service

import (
	"encoding/json"
	"fmt"
	"os"
	"testing"

	"github.com/mhsanaei/3x-ui/v2/database/model"
)

func TestSmileTunnelRates(t *testing.T) {
	path := newLimiterSidecar(t)
	var listeners []any
	for i, proto := range []model.Protocol{model.WGC, model.OPENVPN, model.L2TP} {
		name := string(proto)
		client := addressedClient(name, 0)
		client["speedLimitDown"] = 512
		if os.Getenv("SMILE_RATE_5000") == "1" {
			client["speedLimitDown"] = 5000
		}
		client["speedLimitUp"] = 768
		subnet := []int{7, 2, 0}[i]
		in := seedAddressedInbound(t, proto, 29901+i, map[string]any{
			"ipRanges":  []string{fmt.Sprintf("10.%d.9.2-10.%d.9.254", subnet, subnet)},
			"userLimit": 1, "tcpEnable": false, "udpEnable": true,
			"clients":   []any{client, addressedClient(name+"-control", 1)},
		})
		switch proto {
		case model.WGC:
			listeners = append(listeners, new(WgcService).GetDokodemoConfig(in))
		case model.OPENVPN:
			listeners = append(listeners, new(OpenVpnService).GetDokodemoConfig(in))
		case model.L2TP:
			listeners = append(listeners, new(L2tpService).GetDokodemoConfig(in))
		}
	}
	WriteSpeedLimits()
	raw, err := os.ReadFile(path)
	if err != nil {
		t.Fatal(err)
	}
	var doc speedLimitDoc
	if json.Unmarshal(raw, &doc) != nil || len(doc.Users) != 3 {
		t.Fatalf("policy: %s", raw)
	}
	for _, u := range doc.Users {
		want := int64(524288)
		if os.Getenv("SMILE_RATE_5000") == "1" {
			want = 5000 * 1024
		}
		if u.DownBps != want || u.UpBps != 786432 || len(u.IPs) != 1 {
			t.Fatalf("rate: %+v", u)
		}
	}
	if dir := os.Getenv("SMILE_TUNNEL_FIXTURE"); dir != "" && os.Getenv("GITHUB_ACTIONS") == "true" {
		data, err := json.Marshal(map[string]any{"inbounds": listeners, "ips": BuildVpnEmailToIPMap(), "policy": doc})
		if err != nil {
			t.Fatal(err)
		}
		if err = os.WriteFile(dir+"/fixture.json", data, 0600); err != nil {
			t.Fatal(err)
		}
	}
}
