import assert from 'node:assert/strict';
import {aiConfigured, conversationalAnswer} from '../server/gemini-assistant.ts';

// No external request or billable key is used by this check.
const originalFetch = globalThis.fetch;
const saved = Object.fromEntries(['GEMINI_API_KEY', 'GEMINI_MODEL', 'OPENAI_API_KEY'].map(key => [key, process.env[key]]));
let calls = 0;
try {
  delete process.env.GEMINI_API_KEY;
  delete process.env.GEMINI_MODEL;
  process.env.OPENAI_API_KEY = 'unused-old-provider-key';
  globalThis.fetch = async () => { throw Error('Unexpected external request'); };
  assert.equal(aiConfigured(), false);
  assert.deepEqual(await conversationalAnswer([], [], 'Tra cứu'), {body: 'Tra cứu', mode: 'RETRIEVAL'});
  process.env.GEMINI_API_KEY = 'test-key-only';
  const history = Array.from({length: 20}, (_, i) => ({role: i % 2 ? 'USER' : 'ASSISTANT', body: i % 2 ? 'Tư vấn laptop' : 'Bạn cần dùng máy làm gì?'}));
  globalThis.fetch = async (url, options) => {
    calls++;
    assert.equal(url, 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent');
    assert.equal(options.headers['x-goog-api-key'], 'test-key-only');
    assert(!url.includes('test-key-only') && !options.headers.Authorization);
    const body = JSON.parse(options.body);
    assert.equal(body.contents.at(-1).parts[0].text, 'Tư vấn laptop');
    assert.equal(body.contents[0].role, 'user');
    assert(body.contents.some(message => message.role === 'model'));
    assert(body.contents.length <= 8 && body.generationConfig.maxOutputTokens === 1800);
    assert(body.systemInstruction.parts.some(part => part.text.includes('Laptop demo')));
    return Response.json({candidates: [{finishReason: 'STOP', content: {parts: [
      {thought: true, text: 'Private reasoning'}, {text: 'Bạn muốn laptop trong ngân sách nào?'},
    ]}}]});
  };
  assert.deepEqual(await conversationalAnswer(history, [{listing_id: 'demo', title: 'Laptop demo', price: 8000000, status: 'ACTIVE'}], 'Tra cứu'), {body: 'Bạn muốn laptop trong ngân sách nào?', mode: 'AI'});
  assert.equal(calls, 1);
  const cases = [
    async () => new Response('private provider detail', {status: 429}),
    async () => new Response('private provider detail', {status: 403}),
    async () => { throw Error('test-key-only'); },
    async () => Response.json({promptFeedback: {blockReason: 'SAFETY'}}),
    async () => Response.json({candidates: [{finishReason: 'MAX_TOKENS', content: {parts: [{text: 'Incomplete'}]}}]}),
  ];
  for (const provider of cases) {
    globalThis.fetch = provider;
    const result = await conversationalAnswer(history, [], 'Tra cứu');
    assert.equal(result.mode, 'RETRIEVAL');
    assert(result.body.includes('Tra cứu') && !result.body.includes('test-key-only') && !result.body.includes('private provider detail'));
  }
  console.log('PASS: Gemini request, history, context, thought filtering, no-key fallback, old OpenAI key ignored, quota/auth/network/safety/truncation fallback. No live API calls.');
} finally {
  globalThis.fetch = originalFetch;
  for (const [key, value] of Object.entries(saved)) {
    if (value === undefined) delete process.env[key]; else process.env[key] = value;
  }
}
