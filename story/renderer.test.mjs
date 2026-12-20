import {test} from 'node:test';
import assert from 'node:assert/strict';
import {headerParts} from './renderer.js';
const display=p=>p.map(x=>x.value).join('');
test('line and order share one header with distinct visual roles',()=>{
 const model={lines:['17'],orders:[['17',['32']]]};
 assert.deepEqual(headerParts(model),[{value:'17',role:'line'},{value:'/32',role:'order'}]);
 assert.equal(display(headerParts(model,false)),'17');
});
test('multi-line header retains known line/order pairing, never invents missing order',()=>{
 const model={lines:['10','93'],orders:[['10',['55']]]};
 assert.equal(display(headerParts(model)),'10/55 + 93');
 assert.equal(display(headerParts(model,false)),'10 + 93');
 assert.equal(display(headerParts({lines:['10','93'],orders:[['10',['55','56']],['93',['21']]]})),'10/55, 56 + 93/21');
});
