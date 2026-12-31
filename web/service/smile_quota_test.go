package service

import (
	"testing"

	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/xray"
)

func TestSmileMixedQuota(t *testing.T) {
	svc := newInboundDB(t)
	const email = "mixed@example.com"
	const gb = int64(1 << 30)
	clients := []map[string]any{addressedClient(email, 0)}
	normal := multiplierInbound(t, model.L2TP, 47601, 1, clients)
	twice := multiplierInbound(t, model.OPENVPN, 47602, 2, clients)
	seedTraffic(t, normal.Id, email, 0, 0, 0, 0, true)
	if err := database.GetDB().Model(&xray.ClientTraffic{}).Where("email = ?", email).Update("total", 100*gb).Error; err != nil {
		t.Fatal(err)
	}
	svc.AddTraffic(nil, []*xray.ClientTraffic{
		{Email: email, InboundId: twice.Id, Down: 8 * gb, Up: 2 * gb},
		{Email: email, InboundId: normal.Id, Down: 10 * gb},
	})
	var row xray.ClientTraffic
	if err := database.GetDB().Where("email = ?", email).First(&row).Error; err != nil {
		t.Fatal(err)
	}
	if row.Total-row.Up-row.Down != 70*gb || row.AllTime != 20*gb {
		t.Fatalf("up %d down %d total %d raw %d", row.Up, row.Down, row.Total, row.AllTime)
	}
}
