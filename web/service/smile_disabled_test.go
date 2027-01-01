package service

import (
	"testing"

	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/xray"
)

func TestSmileFilteredDelete(t *testing.T) {
	svc := newAccountsDB(t)
	user := &model.User{Id: 1, IsSuperAdmin: true}
	a := map[string]any{"email": "one", "enable": true, "id": "user-a"}
	b := map[string]any{"email": "two", "enable": true, "id": "user-b"}
	live := map[string]any{"email": "live", "enable": true, "id": "user-c"}
	first := seedTaggedInbound(t, model.VLESS, 36201, []map[string]any{a, b, live})
	second := seedTaggedInbound(t, model.VLESS, 36202, []map[string]any{a})
	svc.MigrationAccounts()
	for _, name := range []string{"one", "two", "live"} {
		seedAccountTraffic(t, name, first.Id)
	}
	set := func(email string, on bool) {
		t.Helper()
		if err := database.GetDB().Model(&xray.ClientTraffic{}).Where("email = ?", email).Update("enable", on).Error; err != nil {
			t.Fatal(err)
		}
	}
	set("one", false)
	set("two", false)
	req := BulkClientUpdateRequest{Op: "delete", DisabledIDs: map[string]int{}}
	for i := 1; i <= 2; i++ {
		res, err := svc.ListAccounts(user, i, 1, "", "disable", "disable")
		if err != nil || res.Total != 2 || len(res.Rows) != 1 || res.Rows[0].Enable {
			t.Fatalf("disabled page %d: %+v %v", i, res, err)
		}
		r := res.Rows[0]
		req.DisabledIDs[r.Email] = r.Id
		for _, m := range r.Memberships {
			req.Targets = append(req.Targets, BulkClientTarget{InboundId: m.InboundId, Email: r.Email})
		}
	}
	if len(req.Targets) != 3 {
		t.Fatal(req.Targets)
	}
	if res, err := svc.ListAccounts(user, 1, 50, "live", "disable", "disable"); err != nil || res.Total != 0 {
		t.Fatal("search escaped filter")
	}
	set("one", true)
	if _, _, err := new(InboundService).BulkUpdateClients(req); err == nil || len(listedEmails(t, svc)) != 3 {
		t.Fatal("reactivation must cancel batch")
	}
	set("one", false)
	part := req
	part.Targets = req.Targets[:2]
	if _, _, err := new(InboundService).BulkUpdateClients(part); err == nil {
		t.Fatal("partial membership deletion")
	}
	result, _, err := new(InboundService).BulkUpdateClients(req)
	if err != nil || result.Applied != 2 {
		t.Fatalf("delete: %+v %v", result, err)
	}
	for _, id := range []int{first.Id, second.Id} {
		if err := svc.SyncInboundAccounts(database.GetDB(), id); err != nil {
			t.Fatal(err)
		}
	}
	if emails := listedEmails(t, svc); len(emails) != 1 || emails[0] != "live" {
		t.Fatal(emails)
	}
}
