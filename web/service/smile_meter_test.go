package service

import (
	"os"
	"testing"

	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/xray"
)

func TestSmileConcurrentCounters(t *testing.T) {
	svc := newAccountsDB(t)
	const email = "same@example.com"
	a := seedTaggedInbound(t, model.VLESS, 48161, []map[string]any{
		{"id": "3fa85f64-5717-4562-b3fc-2c963f66afa6", "email": email, "enable": true, "totalGB": float64(0)},
	})
	b := seedTaggedInbound(t, model.VLESS, 48162, nil)
	seedAccountOn(t, svc, email, a, b)
	seedAccountTraffic(t, email, a.Id)
	if err := database.GetDB().Model(&model.Inbound{}).Where("id = ?", a.Id).Updates(map[string]any{
		"traffic_multiplier_enable": true, "traffic_multiplier": 2,
	}).Error; err != nil {
		t.Fatal(err)
	}
	rows := []*xray.ClientTraffic{
		{Email: email, SourceTag: b.Tag, CoreCounted: true, Up: 3 * mb, Down: 4 * mb},
		{Email: email, SourceTag: a.Tag, CoreCounted: true, Up: mb, Down: 2 * mb},
	}
	var totals []*xray.Traffic
	if os.Getenv("SMILE_LIVE_METER") == "1" {
		api := new(xray.XrayAPI)
		if err := api.Init(48163); err != nil {
			t.Fatal(err)
		}
		defer api.Close()
		var err error
		totals, rows, err = api.GetTraffic(true)
		if err != nil || len(rows) != 2 {
			t.Fatalf("stats: %v %v", rows, err)
		}
		_, again, err := api.GetTraffic(true)
		if err != nil {
			t.Fatal(err)
		}
		for _, r := range again {
			if r.Up+r.Down != 0 {
				t.Fatal("counter reset failed")
			}
		}
	}
	if err, _, _, _, _ := new(InboundService).AddTraffic(totals, rows); err != nil {
		t.Fatal(err)
	}
	var combined xray.ClientTraffic
	if err := database.GetDB().Where("email = ?", email).First(&combined).Error; err != nil {
		t.Fatal(err)
	}
	first, second := membershipUsageOf(t, email, a.Id), membershipUsageOf(t, email, b.Id)
	t.Logf("billed up/down 2x=%d/%d 1x=%d/%d raw=%d", first.Up, first.Down, second.Up, second.Down, combined.AllTime)
	if first.Up != 2*mb || first.Down != 4*mb || second.Up != 3*mb || second.Down != 4*mb ||
		combined.AllTime != 10*mb || combined.Up+combined.Down != 13*mb {
		t.Fatal("incorrect accounting")
	}
}
