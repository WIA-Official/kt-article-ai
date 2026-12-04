#!/usr/bin/env python3
"""
보도자료 첨부 파일 → JSON {text, images[], format}
지원: .docx / .hwpx / .hwp / .pdf / .txt
사용:  python3 extract_doc.py <input_path> <output_dir>
"""
import sys, os, json, re, zipfile, subprocess, struct, zlib, traceback


IMG_EXT = ('.png', '.jpg', '.jpeg', '.gif', '.webp', '.bmp')


def _is_image_magic(data):
    if not data or len(data) < 4:
        return None
    if data[:4] == b'\x89PNG':
        return '.png'
    if data[:3] == b'\xff\xd8\xff':
        return '.jpg'
    if data[:4] == b'GIF8':
        return '.gif'
    if data[:4] == b'RIFF' and len(data) >= 12 and data[8:12] == b'WEBP':
        return '.webp'
    if data[:2] == b'BM':
        return '.bmp'
    return None


def extract_docx(path, out_dir):
    text_parts = []
    images = []
    with zipfile.ZipFile(path) as z:
        if 'word/document.xml' in z.namelist():
            xml = z.read('word/document.xml').decode('utf-8', 'ignore')
            xml = re.sub(r'</w:p>', '\n', xml)
            text = re.sub(r'<[^>]+>', '', xml)
            text_parts.append(text)
        for name in z.namelist():
            if name.startswith('word/media/') and not name.endswith('/'):
                ext = os.path.splitext(name)[1].lower()
                if ext in IMG_EXT:
                    out = os.path.join(out_dir, os.path.basename(name))
                    with open(out, 'wb') as f:
                        f.write(z.read(name))
                    images.append(out)
    return {'text': '\n\n'.join(text_parts).strip(), 'images': images, 'format': 'docx'}


def extract_hwpx(path, out_dir):
    text_parts = []
    images = []
    with zipfile.ZipFile(path) as z:
        sections = sorted([n for n in z.namelist() if n.startswith('Contents/section') and n.endswith('.xml')])
        for name in sections:
            xml = z.read(name).decode('utf-8', 'ignore')
            texts = re.findall(r'<hp:t>([^<]*)</hp:t>', xml)
            text_parts.append('\n'.join(texts))
        for name in z.namelist():
            if name.startswith('BinData/') and not name.endswith('/'):
                ext = os.path.splitext(name)[1].lower()
                data = z.read(name)
                if ext not in IMG_EXT:
                    guessed = _is_image_magic(data)
                    if not guessed:
                        continue
                    ext = guessed
                out = os.path.join(out_dir, os.path.basename(name))
                if not out.lower().endswith(IMG_EXT):
                    out += ext
                with open(out, 'wb') as f:
                    f.write(data)
                images.append(out)
    return {'text': '\n\n'.join(text_parts).strip(), 'images': images, 'format': 'hwpx'}


def _hwp_decompress(data, compressed):
    if not compressed:
        return data
    try:
        return zlib.decompress(data, -15)
    except Exception:
        try:
            return zlib.decompress(data)
        except Exception:
            return None


def _hwp_parse_records(blob):
    """HWP 5 BodyText section record stream → 텍스트 추출
    각 레코드 헤더: 32bit (tag_id<10 | level<10 | size<12). size==4095면 다음 4바이트가 실제 size.
    PARA_TEXT(tag=67) 안의 UTF-16LE에서 일반 문자(>=0x20 또는 줄바꿈)만 채집.
    """
    out = []
    i = 0
    n = len(blob)
    while i + 4 <= n:
        header = struct.unpack('<I', blob[i:i+4])[0]
        i += 4
        tag_id = header & 0x3FF
        size = (header >> 20) & 0xFFF
        if size == 0xFFF:
            if i + 4 > n:
                break
            size = struct.unpack('<I', blob[i:i+4])[0]
            i += 4
        if i + size > n:
            break
        body = blob[i:i+size]
        i += size
        if tag_id == 67 and size > 0:  # HWPTAG_PARA_TEXT
            text = []
            j = 0
            while j + 2 <= len(body):
                wch = struct.unpack('<H', body[j:j+2])[0]
                j += 2
                # 한글 문서 제어 문자(1~31): 일부는 다음 14바이트가 인라인 데이터
                if 1 <= wch <= 31 and wch not in (10, 13):
                    j += 14
                    continue
                if wch == 0:
                    continue
                try:
                    ch = chr(wch)
                    text.append(ch)
                except Exception:
                    pass
            line = ''.join(text).strip()
            if line:
                out.append(line)
    return out


def extract_hwp(path, out_dir):
    try:
        import olefile
    except ImportError:
        return {'text': '', 'images': [], 'format': 'hwp', 'error': 'olefile 미설치 — sudo pip3 install olefile'}
    if not olefile.isOleFile(path):
        return {'text': '', 'images': [], 'format': 'hwp', 'error': 'OLE 형식 아님'}

    text_parts = []
    images = []
    try:
        with olefile.OleFileIO(path) as ole:
            # FileHeader → 본문 압축 여부
            compressed = False
            try:
                if ole.exists('FileHeader'):
                    fh = ole.openstream('FileHeader').read()
                    if len(fh) >= 37:
                        prop = struct.unpack('<I', fh[36:40])[0] if len(fh) >= 40 else 0
                        compressed = bool(prop & 0x01)
            except Exception:
                compressed = True

            # 본문 — BodyText/Section* (record 파싱)
            body_streams = []
            for stream in ole.listdir():
                if stream and len(stream) >= 2 and stream[0] == 'BodyText' and stream[1].startswith('Section'):
                    body_streams.append(stream)
            body_streams.sort(key=lambda s: s[1])
            for st in body_streams:
                try:
                    data = ole.openstream(st).read()
                    raw = _hwp_decompress(data, compressed)
                    if raw is None:
                        # 압축 플래그가 잘못됐을 수 있음 — 양쪽 모두 시도
                        raw = data
                    lines = _hwp_parse_records(raw)
                    if lines:
                        text_parts.append('\n'.join(lines))
                except Exception:
                    continue

            # 본문 추출이 실패했으면 PrvText fallback (UTF-16LE)
            if not text_parts and ole.exists('PrvText'):
                try:
                    data = ole.openstream('PrvText').read()
                    text_parts.append(data.decode('utf-16-le', 'ignore'))
                except Exception:
                    pass

            # BinData 이미지 추출
            for stream in ole.listdir():
                if stream and len(stream) >= 2 and stream[0] == 'BinData':
                    try:
                        raw = ole.openstream(stream).read()
                    except Exception:
                        continue
                    # zlib 시도
                    decomp = None
                    if compressed:
                        try:
                            decomp = zlib.decompress(raw, -15)
                        except Exception:
                            decomp = None
                    candidate = decomp if decomp else raw
                    ext = _is_image_magic(candidate)
                    if not ext and not decomp:
                        # 비압축 플래그더라도 한 번 더 시도
                        try:
                            decomp2 = zlib.decompress(raw, -15)
                            ext = _is_image_magic(decomp2)
                            if ext:
                                candidate = decomp2
                        except Exception:
                            pass
                    if not ext:
                        continue
                    out = os.path.join(out_dir, f"hwp_{len(images)+1}{ext}")
                    with open(out, 'wb') as f:
                        f.write(candidate)
                    images.append(out)
    except Exception as e:
        return {'text': '\n\n'.join(text_parts).strip(), 'images': images, 'format': 'hwp', 'error': f'parse: {e}'}

    return {'text': '\n\n'.join(text_parts).strip(), 'images': images, 'format': 'hwp'}


def extract_pdf(path, out_dir):
    text = ''
    images = []
    txt_out = os.path.join(out_dir, 'pdf_text.txt')
    try:
        subprocess.run(['/usr/bin/pdftotext', '-layout', path, txt_out], timeout=30, check=False)
        if os.path.exists(txt_out):
            with open(txt_out, 'r', encoding='utf-8', errors='ignore') as f:
                text = f.read()
    except Exception:
        pass
    img_prefix = os.path.join(out_dir, 'pdf_img')
    try:
        subprocess.run(['/usr/bin/pdfimages', '-png', path, img_prefix], timeout=60, check=False)
        for f in sorted(os.listdir(out_dir)):
            if f.startswith('pdf_img-') and f.lower().endswith('.png'):
                images.append(os.path.join(out_dir, f))
    except Exception:
        pass
    return {'text': text.strip(), 'images': images, 'format': 'pdf'}


def extract_txt(path, _):
    with open(path, 'r', encoding='utf-8', errors='ignore') as f:
        text = f.read()
    if text.startswith('﻿'):
        text = text[1:]
    return {'text': text.strip(), 'images': [], 'format': 'txt'}


HANDLERS = {
    'docx': extract_docx,
    'hwpx': extract_hwpx,
    'hwp':  extract_hwp,
    'pdf':  extract_pdf,
    'txt':  extract_txt,
}


def main():
    if len(sys.argv) < 3:
        print(json.dumps({'error': 'usage: extract_doc.py <file> <out_dir>'}))
        sys.exit(1)
    path, out_dir = sys.argv[1], sys.argv[2]
    if not os.path.exists(path):
        print(json.dumps({'error': f'not found: {path}'}))
        sys.exit(1)
    os.makedirs(out_dir, exist_ok=True)
    ext = os.path.splitext(path)[1].lower().lstrip('.')
    if ext == 'doc':
        # 구버전 .doc은 직접 추출 어려움 — antiword 또는 catdoc 필요. 일단 스킵 안내.
        print(json.dumps({'error': 'unsupported format: .doc — please convert to .docx or .hwpx'}, ensure_ascii=False))
        sys.exit(1)
    if ext not in HANDLERS:
        print(json.dumps({'error': f'unsupported: {ext}'}))
        sys.exit(1)
    try:
        result = HANDLERS[ext](path, out_dir)
        if result.get('text'):
            t = re.sub(r'[ \t]+', ' ', result['text'])
            t = re.sub(r'\n{3,}', '\n\n', t)
            result['text'] = t.strip()
        result['text_length'] = len(result.get('text', ''))
        result['image_count'] = len(result.get('images', []))
        print(json.dumps(result, ensure_ascii=False))
    except Exception as e:
        print(json.dumps({'error': str(e), 'trace': traceback.format_exc()}, ensure_ascii=False))
        sys.exit(1)


if __name__ == '__main__':
    main()
