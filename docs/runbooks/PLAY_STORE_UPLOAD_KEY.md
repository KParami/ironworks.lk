# Play Store upload key (IW-152)

The app is signed for the Play Store with an **upload key** that only the owner keeps. Google re-signs the app
with its own app-signing key (Play App Signing), so a lost upload key can be reset through Play Console support,
but it must still be kept safe: whoever holds it can upload updates.

Never put the key file, its passwords or `key.properties` in Git, chat, e-mail, screenshots or AI prompts.

## 1. Make the key (once, on the owner's laptop)

Android Studio ships `keytool`. In Command Prompt:

```
"C:\Program Files\Android\Android Studio\jbr\bin\keytool" -genkeypair -v -keystore "%USERPROFILE%\ironworks-upload.jks" -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```

It asks for a password (twice) and a name/organisation. Use a long password and keep it in a password manager.
Keep `ironworks-upload.jks` **outside** the project folder, with a second copy on a USB drive or other safe place.

## 2. Give it to GitHub (secrets, not files)

PowerShell, to turn the key into text:

```
[Convert]::ToBase64String([IO.File]::ReadAllBytes("$env:USERPROFILE\ironworks-upload.jks")) | Set-Clipboard
```

GitHub → repository → Settings → Secrets and variables → Actions → **New repository secret**:

| Name | Value |
|---|---|
| `ANDROID_UPLOAD_KEYSTORE_B64` | paste (the clipboard from the command above) |
| `ANDROID_UPLOAD_STORE_PASSWORD` | the keystore password |
| `ANDROID_UPLOAD_KEY_PASSWORD` | the key password (same as above unless you chose another) |
| `ANDROID_UPLOAD_KEY_ALIAS` | `upload` |

And under **Variables**: `PROD_API_BASE_URL` = the live API, e.g. `https://ironworks.lk/api/v1` (only once the live server exists).

## 3. Build

Every push to `main` then builds `ironworks-play-store-aab` (Actions → mobile → run → Artifacts). The key files exist
only during that step and are deleted at its end. Upload the `.aab` in Play Console → Release → Testing (internal
testing first).

Without the secrets or the variable the step is skipped and nothing else changes.
