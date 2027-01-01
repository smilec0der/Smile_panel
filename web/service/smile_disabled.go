package service

import (
	"encoding/json"
	"errors"

	"github.com/mhsanaei/3x-ui/v2/database"
	"github.com/mhsanaei/3x-ui/v2/database/model"
	"github.com/mhsanaei/3x-ui/v2/xray"
	"gorm.io/gorm"
)

// The controller checks inbound grants and reseller ownership on Targets.
// Never derive additional targets from the browser's id map.
func deleteDisabledAccounts(req BulkClientUpdateRequest) (BulkClientUpdateResult, map[string]bool, error) {
	changed := errors.New("client status or memberships changed; refresh the disabled list")
	touched := map[string]bool{}
	result := BulkClientUpdateResult{}
	err := database.GetDB().Transaction(func(tx *gorm.DB) error {
		if req.Op != "delete" || len(req.DisabledIDs) == 0 || len(req.DisabledIDs) > 500 {
			return changed
		}
		names := map[int]string{}
		wanted := map[int]map[int]bool{}
		ids := []int{}
		for _, target := range req.Targets {
			id := req.DisabledIDs[target.Email]
			if id <= 0 || target.InboundId < 0 || accountKey(target.Email) == "" {
				return changed
			}
			if wanted[id] == nil {
				ids = append(ids, id)
				wanted[id] = map[int]bool{}
				names[id] = target.Email
			}
			wanted[id][target.InboundId] = true
		}
		if len(names) != len(req.DisabledIDs) {
			return changed
		}
		var accounts []model.Account
		if err := tx.Where("id IN ?", ids).Find(&accounts).Error; err != nil {
			return err
		}
		if len(accounts) != len(ids) {
			return changed
		}
		keys := []string{}
		for _, a := range accounts {
			if a.Email != names[a.Id] {
				return changed
			}
			keys = append(keys, accountKey(a.Email))
		}
		var stats []xray.ClientTraffic
		if err := tx.Where("LOWER(TRIM(email)) IN ?", keys).Find(&stats).Error; err != nil {
			return err
		}
		hasCounter := map[string]bool{}
		for _, stat := range stats {
			if stat.Enable {
				return changed
			}
			hasCounter[accountKey(stat.Email)] = true
		}
		for _, a := range accounts {
			if !hasCounter[accountKey(a.Email)] && a.Enable {
				return changed
			}
		}
		var links []model.AccountInbound
		if err := tx.Where("account_id IN ?", ids).Find(&links).Error; err != nil {
			return err
		}
		byInbound := map[int]map[string]bool{}
		for _, link := range links {
			m := wanted[link.AccountId]
			if !m[link.InboundId] || m[0] {
				return changed
			}
			delete(m, link.InboundId)
			if byInbound[link.InboundId] == nil {
				byInbound[link.InboundId] = map[string]bool{}
			}
			byInbound[link.InboundId][accountKey(names[link.AccountId])] = true
		}
		for _, m := range wanted {
			if len(m) > 0 && !(len(m) == 1 && m[0]) {
				return changed
			}
		}
		for id, remove := range byInbound {
			var in model.Inbound
			if err := tx.First(&in, id).Error; err != nil {
				return err
			}
			var settings map[string]json.RawMessage
			var clients []json.RawMessage
			if json.Unmarshal([]byte(in.Settings), &settings) != nil || json.Unmarshal(settings["clients"], &clients) != nil {
				return changed
			}
			kept := make([]json.RawMessage, 0, len(clients))
			for _, raw := range clients {
				var c struct{ Email string }
				if json.Unmarshal(raw, &c) != nil {
					return changed
				}
				key := accountKey(c.Email)
				if remove[key] {
					delete(remove, key)
				} else {
					kept = append(kept, raw)
				}
			}
			if len(remove) != 0 {
				return changed
			}
			data, err := json.Marshal(kept)
			if err != nil {
				return err
			}
			settings["clients"] = data
			data, err = json.Marshal(settings)
			if err != nil {
				return err
			}
			if err := tx.Model(&in).Update("settings", string(data)).Error; err != nil {
				return err
			}
			touched[string(in.Protocol)] = true
		}
		if err := tx.Where("LOWER(TRIM(client_email)) IN ?", keys).Delete(&model.InboundClientIps{}).Error; err != nil {
			return err
		}
		if err := tx.Where("LOWER(TRIM(email)) IN ?", keys).Delete(&xray.ClientTraffic{}).Error; err != nil {
			return err
		}
		if err := tx.Where("account_id IN ?", ids).Delete(&model.AccountInbound{}).Error; err != nil {
			return err
		}
		return tx.Where("id IN ?", ids).Delete(&model.Account{}).Error
	})
	if err == nil {
		result.Applied = len(req.DisabledIDs)
	}
	return result, touched, err
}
