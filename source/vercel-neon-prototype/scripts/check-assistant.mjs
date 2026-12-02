import assert from 'node:assert/strict';

const base = process.argv[2] || 'http://127.0.0.1:3000';
let cookie = '', checks = 0;
async function request(path, method = 'GET', body, status = 200) {
  const response = await fetch(`${base}/api${path}`, {
    method, headers: {Cookie: cookie, ...(body ? {'Content-Type': 'application/json'} : {})},
    ...(body ? {body: JSON.stringify(body)} : {}), signal: AbortSignal.timeout(45000),
  });
  assert.equal(response.status, status, path); checks++;
  const value = await response.json();
  if (status < 400) { assert.equal(value.success, true, path); checks++; }
  return {data: value.data, cookie: response.headers.getSetCookie().map(v => v.split(';')[0]).join('; ')};
}
cookie = (await request('/demo/identity')).cookie;
assert(cookie); checks++;
const {thread} = (await request('/assistant/threads', 'POST', {}, 201)).data;
assert(thread.id && thread.status === 'OPEN' && Array.isArray(thread.messages)); checks++;
assert.equal(thread.messages.length, 0); checks++;
const path = `/assistant/threads/${thread.id}`;
const input = {body: 'Chọn laptop dưới 10 triệu', client_key: crypto.randomUUID()};
const answer = (await request(`${path}/messages`, 'POST', input)).data;
assert.equal(answer.messages.length, 2); checks++;
const reply = answer.messages[1];
assert(reply.role === 'ASSISTANT' && reply.body && reply.payload.sources.length); checks++;
assert(reply.payload.products.length && reply.payload.products.every(p => p.price < 10000000)); checks++;
assert.deepEqual((await request(path)).data, answer); checks++;
assert.equal((await request(`${path}/messages`, 'POST', input)).data.messages.length, 2); checks++;
await request(`${path}/messages/${reply.id}/feedback`, 'POST', {helpful: true});
assert.equal((await request(path)).data.messages[1].helpful, true); checks++;
const ownerCookie = cookie;
// A new visitor must not read the first visitor's chat history.
cookie = '';
cookie = (await request('/demo/identity')).cookie;
await request(path, 'GET', undefined, 404);
cookie = ownerCookie;
await request(path, 'DELETE');
await request(path, 'GET', undefined, 404);
console.log(JSON.stringify({passed: true, checks, url: base, flow: 'guest chat creation, answer, history, retry, feedback, privacy, reset'}));
