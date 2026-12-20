package routeros

import (
	"testing"

	"github.com/go-routeros/routeros/v3"
	"github.com/go-routeros/routeros/v3/proto"
)

func TestParseCount(t *testing.T) {
	tests := []struct {
		name  string
		reply *routeros.Reply
		want  int
		ok    bool
	}{
		{name: "nil reply", reply: nil, ok: false},
		{name: "missing done", reply: &routeros.Reply{}, ok: false},
		{name: "missing ret", reply: &routeros.Reply{Done: proto.NewSentence()}, ok: false},
		{name: "valid", reply: &routeros.Reply{Done: sentenceWithRet("12")}, want: 12, ok: true},
		{name: "negative", reply: &routeros.Reply{Done: sentenceWithRet("-1")}, ok: false},
		{name: "invalid", reply: &routeros.Reply{Done: sentenceWithRet("many")}, ok: false},
	}

	for _, tt := range tests {
		t.Run(tt.name, func(t *testing.T) {
			got, ok := parseCount(tt.reply)
			if got != tt.want || ok != tt.ok {
				t.Fatalf("parseCount() = (%d, %v), want (%d, %v)", got, ok, tt.want, tt.ok)
			}
		})
	}
}

func sentenceWithRet(value string) *proto.Sentence {
	sentence := proto.NewSentence()
	sentence.Map["ret"] = value
	return sentence
}
