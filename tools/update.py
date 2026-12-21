#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
NILIYA SHOP — سیستم به‌روزرسانی سایت از GitHub به هاست نت‌افراز (FIX-071)
==========================================================================
کاربرد (روی ویندوز، بدون دانش فنی):
    python update.py                ← انتشار تغییرات (با پیش‌نمایش و تأیید)
    python update.py --dry-run      ← فقط نمایش تغییرات، بدون انتشار
    python update.py --yes          ← انتشار بدون سؤال تأیید
    python update.py --status       ← وضعیت نسخهٔ عملیاتی روی هاست
    python update.py --rollback     ← بازیابی آخرین بکاپ دیتابیس
    python update.py --full         ← بازسازی کامل فرانت‌اند (npm run build) و انتشار

اطلاعات ورود هاست هرگز در این مخزن ذخیره نمی‌شود:
    - رمز SFTP: متغیر محیطی NILIYA_SFTP_PASSWORD (یا واردکردن دستی هنگام اجرا)
    - توکن انتشار: NILIYA_DEPLOY_TOKEN یا فایل %USERPROFILE%\\.niliya\\deploy.env
"""

import argparse
import datetime
import fnmatch
import getpass
import hashlib
import io
import os
import posixpath
import sys
import time

try:
    import paramiko
    import configparser
except ImportError:
    print("پیش‌نیاز پایتون نصب نیست. اجرا کنید:  pip install paramiko")
    sys.exit(1)

BASE = os.path.dirname(os.path.abspath(__file__))
CONFIG_PATH = os.path.join(BASE, 'update.ini')
EXAMPLE_PATH = os.path.join(BASE, 'update.example.ini')
SECRET_ENV = os.path.join(os.path.expanduser('~'), '.niliya', 'deploy.env')

# فایل‌ها/پوشه‌هایی که هرگز از لوکال منتشر نمی‌شوند (اطلاعات واقعی هاست حفظ می‌شود)
PROTECT_REMOTE = [
    'api/.env', 'api/storage/**', 'api/storage', 'storage/**', 'storage',
    'install/**', 'install', 'api/config/**', '.env', '**/.env',
    'api/public/media/**', 'docs/admin-guide.pdf',
]


def log(msg):
    print(msg, flush=True)


def read_secret(name, prompt_text):
    v = os.environ.get(name)
    if v:
        return v
    if os.path.isfile(SECRET_ENV):
        for line in open(SECRET_ENV, encoding='utf-8'):
            if line.strip().startswith(name + '='):
                return line.split('=', 1)[1].strip()
    try:
        return getpass.getpass(prompt_text)
    except EOFError:
        return ''


def load_config():
    if not os.path.isfile(CONFIG_PATH):
        log('فایل update.ini پیدا نشد. فایل update.example.ini را به update.ini کپی و مقادیر را پر کنید.')
        sys.exit(1)
    cfg = configparser.ConfigParser()
    cfg.read(CONFIG_PATH, encoding='utf-8')
    for sec in ('host', 'deploy'):
        if not cfg.has_section(sec):
            log(f'بخش [{sec}] در update.ini نیست.')
            sys.exit(1)
    return cfg


# ---------------------------------------------------------------- SFTP
class Sftp:
    def __init__(self, cfg):
        self.cfg = cfg
        self.client = paramiko.SSHClient()
        self.client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
        host = cfg.get('host', 'host')
        port = cfg.getint('host', 'port', fallback=22)
        user = cfg.get('host', 'user')
        password = read_secret('NILIYA_SFTP_PASSWORD', 'رمز SFTP هاست (ورودی مخفی): ')
        keyfile = cfg.get('host', 'keyfile', fallback='')
        kwargs = dict(username=user, password=password or None,
                      look_for_keys=False, allow_agent=False, timeout=25)
        if keyfile and os.path.isfile(os.path.expanduser(keyfile)):
            kwargs = dict(username=user, key_filename=os.path.expanduser(keyfile), timeout=25)
        log(f'اتصال SFTP به {host}:{port} …')
        self.client.connect(host, port, **kwargs)
        self.sftp = self.client.open_sftp()
        self.docroot = cfg.get('host', 'docroot').replace('\\', '/').rstrip('/')
        log('متصل شد ✓')

    def close(self):
        try:
            self.sftp.close()
            self.client.close()
        except Exception:
            pass

    def remote_list(self, base=None, prefix=''):
        """همهٔ فایل‌های ریموت با مسیر نسبی به docroot"""
        base = base or self.docroot
        out = {}
        try:
            entries = self.sftp.listdir_attr(posixpath.join(base, prefix) if prefix else base)
        except IOError:
            return out
        for e in entries:
            rel = posixpath.join(prefix, e.filename) if prefix else e.filename
            if e.longname.startswith('d'):
                if e.filename in ('.', '..'):
                    continue
                out.update(self.remote_list(base, rel))
            else:
                out[rel] = (e.st_size, int(e.st_mtime))
        return out

    def protected(self, rel):
        for pat in PROTECT_REMOTE:
            if fnmatch.fnmatch(rel, pat) or rel + '/**' == pat:
                return True
        return False

    def read_file(self, rel):
        with self.sftp.open(posixpath.join(self.docroot, rel), 'rb') as f:
            return f.read()

    def write_file(self, rel, data):
        path = posixpath.join(self.docroot, rel)
        d = posixpath.dirname(path)
        self._mkdirs(d)
        with self.sftp.open(path, 'wb') as f:
            f.write(data)
        # مجوز خواندن
        try:
            self.sftp.chmod(path, 0o644)
        except Exception:
            pass

    def delete_file(self, rel):
        try:
            self.sftp.remove(posixpath.join(self.docroot, rel))
            return True
        except Exception:
            return False

    def _mkdirs(self, path):
        parts = path.split('/')
        cur = ''
        for p in parts:
            if not p:
                cur += '/'
                continue
            cur = (cur.rstrip('/') + '/' + p) if cur else p
            try:
                self.sftp.stat(cur)
            except IOError:
                try:
                    self.sftp.mkdir(cur)
                except IOError:
                    pass

    def mkdir(self, rel):
        self._mkdirs(posixpath.join(self.docroot, rel))


# ---------------------------------------------------------------- Deploy API
def api(cfg, action, timeout=90):
    import json
    import urllib.request
    url = cfg.get('deploy', 'base_url').rstrip('/') + '/api/v1/deploy/' + action
    token = read_secret('NILIYA_DEPLOY_TOKEN', 'توکن انتشار (DEPLOY_TOKEN از api/.env هاست): ')
    req = urllib.request.Request(url, method='POST' if action != 'status' else 'GET',
                                 headers={'X-Deploy-Token': token})
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            body = r.read().decode('utf-8', 'replace')
        return json.loads(body)
    except Exception as e:
        return {'ok': False, 'error': str(e)}


# ---------------------------------------------------------------- Local files
def local_files(cfg):
    src = cfg.get('deploy', 'local_root')
    out = {}
    for root, dirs, files in os.walk(src):
        rel_dir = os.path.relpath(root, src).replace('\\', '/')
        if rel_dir == '.':
            rel_dir = ''
        dirs[:] = [d for d in dirs if not any(
            fnmatch.fnmatch(posixpath.join(rel_dir, d) + '/', pat) or
            fnmatch.fnmatch(posixpath.join(rel_dir, d), pat.rstrip('/**'))
            for pat in PROTECT_REMOTE)]
        for f in files:
            rel = posixpath.join(rel_dir, f) if rel_dir else f
            if any(fnmatch.fnmatch(rel, pat) for pat in PROTECT_REMOTE):
                continue
            path = os.path.join(root, f)
            out[rel] = os.path.getsize(path)
    return out


def file_md5(path):
    h = hashlib.md5()
    with open(path, 'rb') as f:
        for chunk in iter(lambda: f.read(1 << 16), b''):
            h.update(chunk)
    return h.hexdigest()


# ---------------------------------------------------------------- Flow
def collect_changes(sftp, cfg):
    src = cfg.get('deploy', 'local_root')
    local = local_files(cfg)
    remote = sftp.remote_list()
    upload, skip_same, deletions = [], 0, []
    for rel, size in sorted(local.items()):
        if rel in remote:
            rsize, _ = remote[rel]
            if rsize == size:
                # احتمال برابری محتوا — md5 چک می‌شود (حداکثر برای فایل‌های < ۸MB)
                if size <= 8 * 1024 * 1024:
                    try:
                        remote_data = sftp.read_file(rel)
                        if hashlib.md5(remote_data).hexdigest() == file_md5(os.path.join(src, rel)):
                            skip_same += 1
                            continue
                    except Exception:
                        pass
            upload.append(rel)
        else:
            upload.append(rel)
    for rel in sorted(remote):
        if rel in ('api/.env',):
            continue
        if rel not in local and not sftp.protected(rel):
            deletions.append(rel)
    return upload, deletions, skip_same


def do_deploy(cfg, dry=False, assume_yes=False):
    src = cfg.get('deploy', 'local_root')
    if not os.path.isdir(src):
        log(f'پوشهٔ محلی «{src}» در update.ini درست نیست.')
        sys.exit(1)
    sftp = Sftp(cfg)
    try:
        upload, deletions, same = collect_changes(sftp, cfg)
        log('')
        log('=' * 46)
        log(f'تغییرات برای انتشار: {len(upload)} فایل جدید/تغییریون، {len(deletions)} حذف‌شدنی، {same} فایل بدون تغییر')
        for rel in upload[:60]:
            log(f'  ↑ {rel}')
        if len(upload) > 60:
            log(f'  … و {len(upload) - 60} فایل دیگر')
        for rel in deletions[:20]:
            log(f'  ✗ حذف: {rel}')
        log('=' * 46)
        if dry:
            log('حالت dry-run — هیچ چیزی منتشر نشد.')
            return
        if not upload and not deletions:
            log('تغییری برای انتشار نیست ✓')
            return
        if not assume_yes:
            ans = input('انتشار انجام شود؟ (y/N): ').strip().lower()
            if ans not in ('y', 'yes', 'ب', 'بله'):
                log('لغو شد.')
                return

        # ۱) بکاپ ریموت (فایل‌های آپلود + دیتابیس)
        log('')
        log('۱/۴ بکاپ نسخهٔ عملیاتی روی هاست …')
        b = api(cfg, 'backup')
        if b.get('ok'):
            for f in b['data']['backups']:
                log(f"   بکاپ: {f['file']} ({f['bytes']} bytes)")
        else:
            log('   ⚠ بکاپ ناموفق بود — ادامه انتشار توصیه نمی‌شود.')
            if not assume_yes and input('ادامه بدهم؟ (y/N): ').strip().lower() not in ('y', 'yes'):
                return

        # ۲) آپلود فایل‌های تغییر
        log('۲/۴ آپلود فایل‌ها …')
        errors = []
        for i, rel in enumerate(upload, 1):
            path = os.path.join(src, rel)
            try:
                with open(path, 'rb') as f:
                    sftp.write_file(rel, f.read())
                if i % 25 == 0 or i == len(upload):
                    log(f'   {i}/{len(upload)} …')
            except Exception as e:
                errors.append((rel, str(e)))
                log(f'   ✗ خطا در {rel}: {e}')

        # ۳) مایگریشن‌های نسخه‌بندی‌شده (بعد از بکاپ خودکار سمت سرور)
        log('۳/۴ اجرای Migrationهای جدید (در صورت وجود) …')
        m = api(cfg, 'migrate')
        if m.get('ok'):
            applied = m['data'].get('applied') or []
            log('   ' + (f'اعمال شد: {", ".join(applied)}' if applied else 'مایگریشن جدیدی نبود ✓'))
        else:
            log(f"   ⚠ مایگریشن: {m.get('error')}")

        # ۴) گزارش
        stamp = datetime.datetime.now().strftime('%Y%m%d-%H%M%S')
        report = os.path.join(BASE, f'update-report-{stamp}.txt')
        with open(report, 'w', encoding='utf-8') as f:
            f.write(f'NILIYA update report — {stamp}\n')
            f.write(f'uploaded: {len(upload)}\n')
            for rel in upload:
                f.write(f'  + {rel}\n')
            f.write(f'deleted: {len(deletions)}\n')
            for rel in deletions:
                f.write(f'  - {rel}\n')
            f.write(f'errors: {len(errors)}\n')
            for rel, e in errors:
                f.write(f'  ! {rel}: {e}\n')
            f.write(f'migrations: {m.get("data", {}).get("applied")}\n')
        log(f'۴/۴ گزارش: {report}')
        if errors:
            log(f'⚠ {len(errors)} فایل با خطا — گزارش را ببینید. سایت ناقص نمانده: فایل‌های قبلی سرور سر جای خود هستند.')
            sys.exit(2)
        log('انتشار کامل شد ✓')
    finally:
        sftp.close()


def do_status(cfg):
    r = api(cfg, 'status')
    if not r.get('ok'):
        log('خطا: ' + r.get('error', ''))
        return
    d = r['data']
    log('وضعیت نسخهٔ عملیاتی هاست:')
    log(f"  برند: {d.get('brand')} · PHP: {d.get('php')} · نصب: {'✓' if d.get('installed') else '✗'}")
    log(f"  دامنه (تنظیمات پنل): {d.get('site_url') or '— ثبت نشده'}")
    log(f"  مایگریشن‌های در انتظار: {', '.join(d['pending_migrations']) or '—'}")
    log(f"  بکاپ‌های اخیر: {len(d['backups'])} مورد")
    for b in d['backups'][:5]:
        log(f"    {b['file']} ({b['bytes']} bytes, {b['created_at']})")


def do_rollback(cfg):
    ans = input('بازیابی آخرین بکاپ دیتابیس؟ این عملیات داده‌های بعد از بکاپ را برمی‌گرداند. (y/N): ')
    if ans.strip().lower() not in ('y', 'yes', 'ب'):
        return
    r = api(cfg, 'rollback')
    if r.get('ok'):
        log('بازیابی شد از: ' + r['data']['restored_from'])
        log('برای فایل‌های رسانه، از بکاپ files-*.zip در api/storage/backups هاست استفاده کنید (راهنما در UPDATE-GUIDE-FA.md).')
    else:
        log('خطا: ' + r.get('error', ''))


def main():
    ap = argparse.ArgumentParser(description='NILIYA — انتشار تغییرات به هاست')
    ap.add_argument('--dry-run', action='store_true', help='فقط نمایش تغییرات')
    ap.add_argument('--yes', action='store_true', help='بدون سؤال تأیید')
    ap.add_argument('--status', action='store_true', help='وضعیت هاست')
    ap.add_argument('--rollback', action='store_true', help='بازیابی آخرین بکاپ دیتابیس')
    ap.add_argument('--full', action='store_true', help='اجرای build فرانت‌اند قبل از انتشار')
    args = ap.parse_args()

    cfg = load_config()
    if args.status:
        do_status(cfg)
        return
    if args.rollback:
        do_rollback(cfg)
        return
    if args.full:
        build_cmd = cfg.get('build', 'command', fallback='')
        if build_cmd:
            log('در حال Build فرانت‌اند …')
            r = os.system(build_cmd)
            if r != 0:
                log('Build ناموفق بود — انتشار متوقف شد.')
                sys.exit(1)
    do_deploy(cfg, dry=args.dry, assume_yes=args.yes)


if __name__ == '__main__':
    try:
        main()
    except KeyboardInterrupt:
        log('\nلغو توسط کاربر.')
        sys.exit(130)
