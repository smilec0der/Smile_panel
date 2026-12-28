// Package crypto provides cryptographic utilities for password hashing and verification.
package crypto

import (
	"crypto/sha512"
	"encoding/base64"
	"strings"

	"golang.org/x/crypto/bcrypt"
)

// Only long input uses a tagged prehash. Existing bcrypt rows keep their format.
const longPrefix = "sha384-bcrypt:"

func longInput(password string) []byte {
	digest := sha512.Sum384([]byte(password))
	return []byte(base64.RawStdEncoding.EncodeToString(digest[:]))
}

// HashPasswordAsBcrypt generates a bcrypt hash of the given password.
func HashPasswordAsBcrypt(password string) (string, error) {
	input, prefix := []byte(password), ""
	if len(input) > 72 {
		input, prefix = longInput(password), longPrefix
	}
	hash, err := bcrypt.GenerateFromPassword(input, bcrypt.DefaultCost)
	if err != nil {
		return "", err
	}
	return prefix + string(hash), nil
}

// CheckPasswordHash verifies if the given password matches the bcrypt hash.
func CheckPasswordHash(hash, password string) bool {
	if strings.HasPrefix(hash, longPrefix) {
		return len(password) > 72 && bcrypt.CompareHashAndPassword([]byte(strings.TrimPrefix(hash, longPrefix)), longInput(password)) == nil
	}
	return len(password) <= 72 && bcrypt.CompareHashAndPassword([]byte(hash), []byte(password)) == nil
}
