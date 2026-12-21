/// SocketException on phones, a stand-in on the web, so the app also builds for the browser demo (IW-146).
export 'socket_web.dart' if (dart.library.io) 'socket_io.dart';
