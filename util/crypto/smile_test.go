package crypto

import (
	"strings"
	"testing"
)

func TestSmilePasswords(t *testing.T) {
	for _, p := range []string{"1", " !رمز  ", strings.Repeat("x", 72), strings.Repeat("آ", 120)} {
		h, err := HashPasswordAsBcrypt(p)
		if err != nil || !CheckPasswordHash(h, p) || CheckPasswordHash(h, p+"x") {
			t.Fatal("password round trip failed")
		}
	}
}
