# Common passwords

The local list of common passwords. Sign-up and password reset refuse any password on it, and
CommonPasswords also refuses a listed word with only digits and symbols added, or one short piece
repeated. When Pwned Passwords can't be reached, this list is the only check.

## What the file holds

`sha256-16.txt` has 30,000 lines. Each is the first 16 hex characters of the SHA-256 hash of one
lowercased password, sorted. The passwords themselves are not in this repo, so the list carries no
readable words, and some of them are offensive. 16 hex characters are 64 bits, so a wrong match
between 30,000 entries and a new password is out of reach.

## Where it comes from

The 30,000 most common passwords from the "passwords" frequency list in zxcvbn 4.5.0 for Python
(https://pypi.org/project/zxcvbn/4.5.0/, file `zxcvbn/frequency_lists.py`), which republishes the
list from Dropbox's zxcvbn. It is MIT licensed: LICENSE.txt in this folder.

## How it was made

```python
import re, hashlib
src = open('zxcvbn/frequency_lists.py').read()
words = re.search(r'"passwords": "([^"]*)"', src).group(1).split(',')
hashes = sorted({hashlib.sha256(w.lower().encode()).hexdigest()[:16] for w in words if w})
open('sha256-16.txt', 'w').write('\n'.join(hashes) + '\n')
```
