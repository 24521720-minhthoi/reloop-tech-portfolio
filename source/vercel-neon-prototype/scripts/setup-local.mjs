import {randomBytes} from 'node:crypto';
import {existsSync,writeFileSync} from 'node:fs';
if(existsSync('.env.local'))console.log('Đã có cấu hình local, giữ nguyên.');
else{writeFileSync('.env.local',`RELOOP_LOCAL_DB=1\nRELOOP_SESSION_SECRET=${randomBytes(48).toString('hex')}\n`,{flag:'wx',mode:0o600});console.log('Đã chuẩn bị cấu hình local và khóa phiên riêng.');}
