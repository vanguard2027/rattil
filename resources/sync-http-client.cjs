// InfinityFree JS-challenge bridge for the local DB sync command.
// Reads a JSON request {method, url, headers, body} from stdin and writes
// JSON {status, body} to stdout. If the first response is the hosting
// provider's JavaScript anti-bot page, it solves it exactly like a browser
// (fetch /aes.js, run slowAES.decrypt, retry with the __test cookie).
const fs = require('fs');

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

async function solveChallenge(html, url) {
  const matches = [...html.matchAll(/toNumbers\("([0-9a-fA-F]+)"\)/g)].map((x) => x[1]);
  if (matches.length < 3) {
    return null;
  }
  const aesCode = await (await fetch(new URL('/aes.js', url).toString(), { headers: { 'User-Agent': UA } })).text();
  eval(aesCode); // defines slowAES, same as the browser page does
  const toNumbers = (d) => {
    const e = [];
    d.replace(/(..)/g, (h) => e.push(parseInt(h, 16)));
    return e;
  };
  const toHex = function () {
    let s = '';
    for (let i = 0; i < this.length; i++) {
      s += (this[i] < 16 ? '0' : '') + this[i].toString(16);
    }
    return s.toLowerCase();
  };
  const plain = slowAES.decrypt(toNumbers(matches[2]), 2, toNumbers(matches[0]), toNumbers(matches[1]));
  return toHex.apply(plain);
}

async function main() {
  const input = JSON.parse(fs.readFileSync(0, 'utf8'));
  const { method, url, headers = {}, body = null } = input;
  const baseHeaders = { 'User-Agent': UA, Accept: 'application/json', ...headers };

  const doFetch = (extra = {}) =>
    fetch(url, {
      method,
      headers: { ...baseHeaders, ...extra },
      body: body ?? undefined,
      redirect: 'manual',
    });

  let res = await doFetch();
  let text = await res.text();

  if (text.includes('slowAES.decrypt')) {
    const cookie = await solveChallenge(text, url);
    if (cookie) {
      res = await doFetch({ Cookie: '__test=' + cookie });
      text = await res.text();
    }
  }

  process.stdout.write(JSON.stringify({ status: res.status, body: text }));
}

main().catch((e) => {
  process.stdout.write(JSON.stringify({ status: 0, body: '', error: String((e && e.message) || e) }));
});
