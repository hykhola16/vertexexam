#!/usr/bin/env python3
import hashlib,secrets
for name in ['OPERATOR']:
 token=secrets.token_hex(32)
 print(f'{name} access token (keep private): {token}')
 print(f'VC_{name}_SHA256={hashlib.sha256(token.encode()).hexdigest()}')
print('VC_WEBHOOK_SECRET='+secrets.token_hex(32))
print('VC_LIVE_SEND=false')
