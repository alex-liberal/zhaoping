// 在可终止的独立线程中只读正文。忽略宏、嵌入对象、批注和外链。
import {unzipSync} from 'fflate';
import * as CFB from 'cfb';

// Word 97–2003 的正文可能分布在多个文本片段。只取主文档字符范围。
function legacy(bytes) {
    if (bytes[0] !== 0xd0 || bytes[1] !== 0xcf) throw Error();
    const file = CFB.read(bytes,{type:'array'});
    const stream = name => new Uint8Array(CFB.find(file,name).content);
    const word = stream('WordDocument');
    const view = new DataView(word.buffer);
    const flags = view.getUint16(10,true);
    if (view.getUint16(0,true)!==0xa5ec || flags & 0x8100) throw Error();
    const table = new DataView(stream(flags & 512 ? '1Table':'0Table').buffer);
    let pos = view.getUint32(418,true);
    const length = view.getUint32(76,true);
    if (!length || length > 100000) throw Error();
    while (table.getUint8(pos) === 1) pos += 3 + table.getUint16(pos+1,true);
    if (table.getUint8(pos)!==2) throw Error();
    const count = (table.getUint32(pos+1,true)-4)/12;
    if (!Number.isInteger(count) || count<1 || count>10000) throw Error();
    pos += 5;
    let text = '';
    for (let i=0;i<count && text.length<length;i++) {
        const size = Math.min(length,table.getUint32(pos+4*i+4,true))-table.getUint32(pos+4*i,true);
        const fc = table.getUint32(pos+4*(count+1)+8*i+2,true);
        const compressed = fc & 0x40000000;
        const start = compressed ? (fc & 0x3fffffff)/2 : fc;
        const end = start + size*(compressed ? 1 : 2);
        if (size<0 || size>length || end>word.length) throw Error();
        text += new TextDecoder(compressed?'windows-1252':'utf-16le').decode(word.subarray(start,end));
    }
    return text.replace(/[\r\x07]/g,'\n');
}

self.onmessage = ({data:{bytes,ext}}) => {
    try {
        if (ext === 'doc') return self.postMessage({text:legacy(bytes)});
        let found = false;
        const files = unzipSync(bytes,{filter(entry) {
            if (entry.name!=='word/document.xml') return false;
            if (found || entry.originalSize>4*1024*1024) throw Error();
            return found = true;
        }});
        const xml = files['word/document.xml'];
        if (!xml || xml.length>4*1024*1024) throw Error();
        self.postMessage({xml:new TextDecoder().decode(xml)});
    } catch {
        self.postMessage({error:true});
    }
};
