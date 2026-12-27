package model

// Incoming credentials are one-way digests. Outbound tokens are needed for polling.
type SmilePeer struct {
    ID uint `json:"id" gorm:"primaryKey"`
    Name string `json:"name"`
    Address string `json:"address"`
    Incoming bool `json:"incoming"`
    PanelAccess bool `json:"panelAccess" gorm:"default:false"`
    Manage bool `json:"manage" gorm:"default:false"`
    IssuerID int `json:"-"`
    Secret string `json:"-" gorm:"uniqueIndex"`
}
