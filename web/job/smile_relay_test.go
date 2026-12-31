package job

import (
	"testing"

	"github.com/mhsanaei/3x-ui/v2/xray"
)

func TestSmileRelayDedup(t *testing.T) {
	seen := []*xray.ClientTraffic{{Email: "x", InboundId: 1}}
	fallback := []*xray.ClientTraffic{
		{Email: "x", InboundId: 1, Up: 30},
		{Email: "x", InboundId: 2, Down: 70},
		{Email: "x", InboundId: 3, Down: 80},
	}
	got := appendUnrecorded(seen, fallback)
	if len(got) != 3 || got[1].Down != 70 || got[2].Down != 80 {
		t.Fatal(got)
	}
}
