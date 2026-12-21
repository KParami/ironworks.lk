/// Web (demo in a browser, IW-146): there is no dart:io, so a stand-in type that is never thrown.
class SocketException implements Exception {
  const SocketException();
}
