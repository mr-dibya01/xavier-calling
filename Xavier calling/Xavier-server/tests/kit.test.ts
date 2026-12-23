import assert from "node:assert/strict";
import test from "node:test";
import { isWrapUp, kitReply, namedKitItems, showsInterest } from "../packages/agent/src/kit";

test("interest is explicit and a bare yes is not interest", () => {
  assert.equal(showsInterest("I am interested in admission"), true);
  assert.equal(showsInterest("course lena hai"), true);
  assert.equal(showsInterest("haan"), false);
  assert.equal(showsInterest("nahi chahiye"), false);
  assert.equal(showsInterest("admission nahi"), false);
});

test("kit reply sends all on yes and only the named files", () => {
  assert.deepEqual(kitReply("haan"), { decline: false, items: ["events", "brochure", "catalog"] });
  assert.deepEqual(kitReply("brochure and catalog"), { decline: false, items: ["brochure", "catalog"] });
  assert.deepEqual(namedKitItems("only the brochure"), ["brochure"]);
  assert.deepEqual(kitReply("nahi"), { decline: true, items: [] });
  assert.equal(kitReply("what is the hostel like"), null);
});

test("wrap up is the end of the chat, not a greeting", () => {
  assert.equal(isWrapUp("bas"), true);
  assert.equal(isWrapUp("thank you"), true);
  assert.equal(isWrapUp("hi"), false);
});
