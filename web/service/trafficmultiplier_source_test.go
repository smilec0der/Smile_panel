package service

import (
	"testing"

	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/xray"
)

func multiplierInbound(t *testing.T, protocol model.Protocol, port int, multiplier float64, clients []map[string]any) *model.Inbound {
	t.Helper()
	inbound := seedInboundWithClients(t, protocol, port, clients)
	err := database.GetDB().Model(&model.Inbound{}).Where("id = ?", inbound.Id).
		Updates(map[string]any{
			"traffic_multiplier_enable": multiplier > 1,
			"traffic_multiplier":        multiplier,
			"traffic_multiplier_after":  0,
		}).Error
	if err != nil {
		t.Fatalf("set multiplier: %v", err)
	}
	inbound.TrafficMultiplierEnable = multiplier > 1
	inbound.TrafficMultiplier = multiplier
	return inbound
}

// A record naming its source inbound bills at THAT inbound's rate, even when the
// account's traffic row names a different one.
func TestBillingUsesTheSourceInboundNotTheHomeInbound(t *testing.T) {
	svc := newInboundDB(t)
	home := multiplierInbound(t, model.L2TP, 47101, 1, []map[string]any{
		{"id": "bob", "password": "pw", "email": "bob@example.com", "enable": true, "slot": float64(0)},
	})
	expensive := multiplierInbound(t, model.OPENVPN, 47102, 5, []map[string]any{
		{"id": "bob", "password": "pw", "email": "bob@example.com", "enable": true, "slot": float64(0)},
	})
	// The single row names the CHEAP inbound.
	seedTraffic(t, home.Id, "bob@example.com", 0, 0, 0, 0, true)

	const mb = int64(1024 * 1024)
	// 10 MB collected FROM the expensive inbound.
	_, _, _, _, _ = svc.AddTraffic(nil, []*xray.ClientTraffic{
		{Email: "bob@example.com", InboundId: expensive.Id, Up: 0, Down: 10 * mb},
	})

	var row xray.ClientTraffic
	if err := database.GetDB().Where("email = ?", "bob@example.com").First(&row).Error; err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got, want := row.Up+row.Down, 50*mb; got != want {
		t.Errorf("billed %d bytes, want %d (5x, the SOURCE inbound's rate, not the home inbound's 1x)", got, want)
	}
	// AllTime stays raw: it is the record of bytes actually moved.
	if row.AllTime != 10*mb {
		t.Errorf("allTime = %d, want the raw %d", row.AllTime, 10*mb)
	}
}

func TestBillingUsesRawBytesWhenSourceIsUnknown(t *testing.T) {
	svc := newInboundDB(t)
	cheap := multiplierInbound(t, model.VLESS, 47201, 1, []map[string]any{
		{"id": "3fa85f64-5717-4562-b3fc-2c963f66afa6", "email": "bob@example.com", "enable": true},
	})
	multiplierInbound(t, model.Trojan, 47202, 4, []map[string]any{
		{"password": "pw", "email": "bob@example.com", "enable": true},
	})
	seedTraffic(t, cheap.Id, "bob@example.com", 0, 0, 0, 0, true)

	const mb = int64(1024 * 1024)
	_, _, _, _, _ = svc.AddTraffic(nil, []*xray.ClientTraffic{
		{Email: "bob@example.com", InboundId: 0, Up: 0, Down: 10 * mb},
	})

	var row xray.ClientTraffic
	if err := database.GetDB().Where("email = ?", "bob@example.com").First(&row).Error; err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got, want := row.Up+row.Down, 10*mb; got != want {
		t.Errorf("billed %d bytes, want %d for an untagged mixed record", got, want)
	}
}

// A single-membership account must bill exactly as it always did.
func TestBillingUnchangedForSingleMembership(t *testing.T) {
	svc := newInboundDB(t)
	only := multiplierInbound(t, model.L2TP, 47301, 3, []map[string]any{
		{"id": "bob", "password": "pw", "email": "bob@example.com", "enable": true, "slot": float64(0)},
	})
	seedTraffic(t, only.Id, "bob@example.com", 0, 0, 0, 0, true)

	const mb = int64(1024 * 1024)
	_, _, _, _, _ = svc.AddTraffic(nil, []*xray.ClientTraffic{
		{Email: "bob@example.com", Up: 0, Down: 10 * mb},
	})

	var row xray.ClientTraffic
	if err := database.GetDB().Where("email = ?", "bob@example.com").First(&row).Error; err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got, want := row.Up+row.Down, 30*mb; got != want {
		t.Errorf("billed %d, want %d", got, want)
	}
}

// SingleInboundIdByEmail reports 0 for an account on two inbounds of one
// protocol, which is the "unknown source" signal. Guessing one of the two would
// silently bill half the customer's traffic at the wrong rate.
func TestSingleInboundIdByEmailReportsAmbiguity(t *testing.T) {
	svc := newInboundDB(t)
	seedInboundWithClients(t, model.OPENVPN, 47401, []map[string]any{
		{"id": "bob", "password": "pw", "email": "bob@example.com", "enable": true, "slot": float64(0)},
		{"id": "solo", "password": "pw", "email": "solo@example.com", "enable": true, "slot": float64(1)},
	})
	second := &model.Inbound{
		UserId: 1, Tag: "openvpn-second", Port: 47402, Protocol: model.OPENVPN, Enable: true,
		Settings: `{"clients":[{"id":"bob","password":"pw","email":"bob@example.com","enable":true,"slot":0}]}`,
	}
	if err := database.GetDB().Create(second).Error; err != nil {
		t.Fatalf("create second inbound: %v", err)
	}

	got := svc.SingleInboundIdByEmail("openvpn")
	if got[accountKey("bob@example.com")] != 0 {
		t.Errorf("bob resolved to inbound %d, want 0: two openvpn inbounds serve them", got[accountKey("bob@example.com")])
	}
	if got[accountKey("solo@example.com")] == 0 {
		t.Error("an unambiguous account resolved to 0, so its bytes would needlessly take the max")
	}
}
