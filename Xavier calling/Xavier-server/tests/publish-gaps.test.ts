import assert from "node:assert/strict";
import test from "node:test";
import { outboundCallLanguage } from "../packages/agent/src/languages.ts";
import { guardWhatsAppText, isWhatsAppOptOut } from "../packages/agent/src/whatsapp-answer.ts";

test("outbound call uses the lead language and keeps auto in Odia", () => {
  assert.equal(outboundCallLanguage("HI"), "HI");
  assert.equal(outboundCallLanguage("en"), "EN");
  assert.equal(outboundCallLanguage("OR"), "OR");
  assert.equal(outboundCallLanguage("AUTO"), "OR");
  assert.equal(outboundCallLanguage(null), "OR");
});

test("whatsapp answers do not carry an unverified fee figure or a payment link and omit payment boilerplate on ordinary lines", () => {
  assert.match(guardWhatsAppText("The fee is Rs 50000 per year."), /counsellor/i);
  assert.doesNotMatch(guardWhatsAppText("The fee is Rs 50000 per year."), /50000|Rs/i);
  assert.match(guardWhatsAppText("Pay now on Razorpay."), /campus accounts counter/i);
  assert.doesNotMatch(guardWhatsAppText("Pay now on Razorpay."), /Razorpay/i);
  assert.equal(guardWhatsAppText("Campus visits are free. This is not a payment."), "Campus visits are free.");
});

test("stop is an opt out", () => {
  assert.equal(isWhatsAppOptOut("Stop"), true);
  assert.equal(isWhatsAppOptOut("unsubscribe."), true);
  assert.equal(isWhatsAppOptOut("what is the hostel?"), false);
});
