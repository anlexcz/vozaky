import assert from 'node:assert/strict';
import {sameIdentity} from '../admin/detail.mjs';
const a={date:'2026-12-25',line:5,order:58};
assert.equal(sameIdentity(a,{...a}),true);
for(const b of [{date:'2026-12-26'},{line:6},{order:59},{order:'58'}])assert.equal(sameIdentity(a,{...a,...b}),false);
console.log('5 detail identity checks passed');
