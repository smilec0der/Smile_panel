package service

import (
	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/logger"
	"github.com/mhsanaei/3x-ui/v2/xray"

	"gorm.io/gorm"
)

// The embedded core emits one counter per (tag, email, direction).
// Legacy counters can only be assigned when their source is unambiguous.
type coreCandidate struct {
	Id       int
	Tag      string
	Protocol model.Protocol
	Email    string
}

// attributeCoreRecords stamps the source inbound onto the core-counted records that
// arrived without one, in place.
//
// inboundTraffics is the same tick's per-inbound totals (the other half of the one
// QueryStats call these records came from), and is what makes rule 3 above possible.
// A nil one is fine: the caller may have collected client traffic without it, and
// then only the unambiguous rules 1-2 apply.
//
// Best-effort by design. Every failure path leaves the records exactly as they
// arrived, which is the behaviour that shipped before any of this existed.
func attributeCoreRecords(tx *gorm.DB, inboundTraffics []*xray.Traffic, records []*xray.ClientTraffic) {
	if tx == nil {
		return
	}

	resolveTagged(tx,records)

	// Only records that (a) came from the core, so their bytes really did enter
	// through an Xray-terminated inbound, and (b) name no inbound yet. A collector
	// that already knows its source is never second-guessed.
	pending := map[string][]*xray.ClientTraffic{}
	for _, record := range records {
		if record == nil || !record.CoreCounted || record.InboundId != 0 || record.SourceTag!="" {
			continue
		}
		if record.Up+record.Down <= 0 {
			// Nothing to attribute, and stamping it would light a membership's lamp
			// for an account that moved no bytes.
			continue
		}
		key := accountKey(record.Email)
		if key == "" {
			continue
		}
		pending[key] = append(pending[key], record)
	}
	if len(pending) == 0 {
		return
	}

	keys := make([]string, 0, len(pending))
	for key := range pending {
		keys = append(keys, key)
	}

	// The memberships, straight off account_inbounds rather than by scanning every
	// inbound's settings JSON: this runs on every traffic tick, and the join is two
	// indexed lookups where the scan is the whole table.
	var rows []coreCandidate
	err := tx.Table("account_inbounds").
		Select("inbounds.id AS id, inbounds.tag AS tag, inbounds.protocol AS protocol, "+
			"LOWER(TRIM(accounts.email)) AS email").
		Joins("JOIN accounts ON accounts.id = account_inbounds.account_id").
		Joins("JOIN inbounds ON inbounds.id = account_inbounds.inbound_id").
		Where("LOWER(TRIM(accounts.email)) IN (?)", keys).
		Scan(&rows).Error
	if err != nil {
		logger.Warning("per-inbound attribution: cannot resolve memberships, leaving this tick's core traffic unattributed: ", err)
		return
	}

	candidates := map[string][]coreCandidate{}
	for _, row := range rows {
		// Rule 1: a pool VPN inbound cannot have produced a user stat, so it is not a
		// candidate no matter what its own counters say.
		if isVpnProtocol(row.Protocol) {
			continue
		}
		candidates[row.Email] = append(candidates[row.Email], row)
	}

	// Rule 3's evidence: which inbounds moved anything at all this tick.
	active := map[string]bool{}
	for _, traffic := range inboundTraffics {
		if traffic != nil && traffic.IsInbound && traffic.Up+traffic.Down > 0 {
			active[traffic.Tag] = true
		}
	}

	for key, pendingRecords := range pending {
		id:=attributableInbound(candidates[key],active)
		for _,record:=range pendingRecords {record.InboundId=id}

	}
}

// attributableInbound applies rules 2 and 3 to one account's candidates, returning 0
// for "still ambiguous".
func attributableInbound(candidates []coreCandidate, active map[string]bool) int {
	switch len(candidates) {
	case 0:
		// No memberships to attribute with. Either the accounts layer has not been
		// migrated on this panel, or the client lives in an inbound's settings without
		// a membership row; both are the pre-existing unattributed case.
		return 0
	case 1:
		// Rule 2. Deliberately NOT also requiring the tag to be active: inbound-level
		// stats can be absent (a tick collected without them, an inbound whose totals
		// were reset in between), and that must not undo an answer that is already
		// forced by there being nothing else it could be.
		return candidates[0].Id
	}
	if len(active) == 0 {
		return 0
	}
	chosen := 0
	for _, candidate := range candidates {
		if !active[candidate.Tag] {
			continue
		}
		if chosen != 0 && chosen != candidate.Id {
			// Two of this account's inbounds were live this tick, so which of them
			// moved these bytes is genuinely unknown. Rule 3 stops here.
			return 0
		}
		chosen = candidate.Id
	}
	return chosen
}

// ResolveTaggedCounters includes idle counters for relay deduplication.
func ResolveTaggedCounters(records []*xray.ClientTraffic) {
	resolveTagged(database.GetDB(),records)
}

func resolveTagged(db *gorm.DB, records []*xray.ClientTraffic) {
	tags:=map[string]int{}
	for _,row:=range records {
		if row!=nil && row.CoreCounted && row.SourceTag!="" && row.InboundId==0 {tags[row.SourceTag]=0}
	}
	if len(tags)==0 || db==nil {return}
	var links []coreCandidate
	if err:=db.Model(&model.Inbound{}).Select("id, tag").Scan(&links).Error;err!=nil {
		logger.Warning("Cannot resolve traffic source tags: ",err)
		return
	}
	for _,link:=range links {tags[link.Tag]=link.Id}
	for _,row:=range records {
		if row!=nil && row.CoreCounted && row.SourceTag!="" && row.InboundId==0 {row.InboundId=tags[row.SourceTag]}
	}
}
