# phpyon-requests

Python's [requests](https://requests.readthedocs.io) for [phpyon](https://www.npmjs.com/package/phpyon), written in PHP.
Uses curl when the server has it, PHP streams otherwise: works on shared hosting.

```
phpyon add requests
```

```python
import requests

r = requests.get("https://api.example.com/users", params={"page": 2}, timeout=5)
if r.ok:
    print(r.json())

r = requests.post("https://api.example.com/users", json={"name": "Ann"}, headers={"X-Key": "..."})
r.raise_for_status()                     # HTTPError for 4xx / 5xx

requests.post(url, data={"a": 1})        # a form
requests.get(url, auth=("user", "pass")) # basic auth
```

| | |
|---|---|
| calls | `get`, `post`, `put`, `patch`, `delete`, `head`, `request(method, url, ...)` |
| arguments | `params`, `data`, `json`, `headers`, `timeout`, `auth`, `allow_redirects`, `verify` |
| Response | `status_code`, `ok`, `text`, `content`, `json()`, `headers`, `header(name)`, `url`, `raise_for_status()` |
| errors | `RequestException` (connection, timeout), `HTTPError`, `JSONDecodeError` |

## Licence

MIT
