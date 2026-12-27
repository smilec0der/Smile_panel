package model

// Incoming credentials are one-way digests. Outbound tokens are needed for polling.
type SmilePeer struct {
    ID uint `json:"id" gorm:"primaryKey"`
    Name string `json:"name"`
    Address string `json:"address"`
    Incoming bool `json:"incoming"`
    Secret string `json:"-" gorm:"uniqueIndex"`
}
