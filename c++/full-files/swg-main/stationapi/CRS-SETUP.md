# CRS support tickets

## WordPress

Install the updated swg-auth plugin. The first WordPress request creates a private database table with the site prefix and the suffix swg_crs. Existing SWG Auth PostgreSQL settings and linked Station IDs are required. Players use /swg-support/ or the [swg_support] shortcode. If you already have a page with that slug, add the shortcode there. Exclude ticket pages from shared page caches.

Administrators use SWG Auth → Support tickets. In Users → Edit User, choose the Staff role and select Support ticket groups. Staff use /staff-tickets/ and see only their assigned categories. Set the menu item's visibility to Staff and admins. Exclude this page from shared caches. Administrators can move tickets between groups and see all categories. Existing swg_support_agent accounts retain their dashboard queue. Clear all group boxes to revoke ticket access.

Web and Account tickets stay on the website and require only a signed-in WordPress account. Other tickets require a linked game character. Missions and Space require a location. The original delivery channel stays with the thread when an administrator moves it.

Staff replies use CSR_ followed by the WordPress login. Email addresses and names containing characters outside letters, digits, underscores and hyphens use CSR_Agent_ followed by the user ID. For a staff member named Pilot, use /tell CSR_Pilot #42 your message. Omitting the ticket number selects the most recent open conversation with that staff alias on the same account and galaxy. The short CRS command still selects the latest conversation across staff. Reserve the CSR_ prefix for support.

Generate a private key with openssl rand -hex 32. In wp-config.php before WordPress loads, set the following with that value.

```php
define( 'SWG_CRS_KEY', 'replace-with-your-generated-64-hex-character-key' );
```

## StationChat host

Use a staging galaxy first. Back up existing source, StationChat configuration and database. Merge the stationapi directory into swg-main/stationapi. The overlay includes the complete Protocol.cpp. Skip the following manual edit if you copied it. To merge into a customized `src/stationchat/protocol/Protocol.cpp`, include `"SupportQueue.hpp"` and insert this block inside `SendInstantMessage::SendInstantMessage` after the source avatar check and before looking up the destination avatar.

```cpp
    if (support::isSupportName(request.destName)) {
        if (!support::reply(srcAvatar, request.destAddress, request.message, request.destName))
            throw ChatResultException(ChatResultCode::DESTAVATARDOESNTEXIST);
        return;
    }
```

From swg-main use the existing build environment and these commands to build the executable without copying sample databases or configuration.

```sh
ant prepare_chat
cmake -S stationapi -B stationapi/build -DCMAKE_RUNTIME_OUTPUT_DIRECTORY="$PWD/chat"
cmake --build stationapi/build --target stationchat
```

Create a private local spool as the StationChat service user.

```sh
install -d -m 700 "$HOME/.swg-crs"
export SWG_CRS_DIR="$HOME/.swg-crs"
```

Set SWG_CRS_DIR to this absolute path in the StationChat service environment and restart the rebuilt StationChat. Use one gateway and one relay per spool. Start the relay separately under the same OS account with PHP CLI 7.4+ and HTTPS streams enabled. Keep the key in a private service environment file. The relay alone needs the WordPress key. Set the URL to your actual WordPress REST route. Map PostgreSQL cluster IDs to exact ChatServer cluster names, preserving case.

```sh
export SWG_CRS_DIR="$HOME/.swg-crs"
export SWG_CRS_URL='https://your-site.example/wp-json/swg-crs/v1/dispatch'
export SWG_CRS_CLUSTERS='{"1":"YourGalaxy"}'
export SWG_CRS_KEY='replace-with-the-same-generated-key'
php stationapi/crs-relay.php
```

Keep the relay running under a service manager. It makes outbound HTTPS requests every three seconds. No public endpoint on StationChat is needed. Do not put the spool under a website directory.

## Check delivery

1. Open a ticket as one character and sign in as another on the same account. Post a staff reply. Check for `chat_sent` and a CSR_Pilot tell prefixed with `[CSR_Pilot]`. This records submission to chat, not a read receipt.
2. Reply with `/tell CSR_Pilot your message`. Check the thread for the responding character. A reply in game or on the website cancels the reminder. Closed tickets cannot accept replies or dispatch reminders.
3. Leave another reply unanswered. After ten minutes from chat delivery or the offline check (`waiting`), one generic mail goes to the ticket character. If that character is no longer enabled, the first enabled character in the same galaxy is used. Only the most recent unanswered staff reply schedules a reminder. The full reply remains on the website.
4. Check the private spool for rejected inbound messages (`*.reply.rejected`). These are retained for staff review. Remove them after review.

## Troubleshooting

- queued means the relay has not claimed the reply. Check the relay console, TLS, REST URL and key.
- dispatch means claimed. Check the spool and relay logs. A ready file waits for the gateway. A result file waits for WordPress acknowledgement. A stale active file without a receipt, or a lost HTTP response, requires manual reconciliation. Do not replay an uncertain delivery. There is no automatic resend after a claim.
- unverified means PostgreSQL could not confirm the linked account and character. Check pdo_pgsql, enabled state, name and object ID.
- unavailable means missing cluster mapping, disconnected gateway or absent SYSTEM avatar. no_avatar indicates an unknown character or Station ID mismatch. ignored means StationChat blocked the sender. failed indicates processing or storage failure. These states do not send fallback mail. Resolve the issue before posting another reply.

Ticket text is retained in WordPress. The relay temporarily stores the pending message locally. For rollback stop the relay, restore the prior gateway and plugin, and preserve the ticket table for review.

## Direct game chat

On Shadhowfire the relay uses SWG_CRS_DIRECT=1. The game ChatServer handles support tells during login and normal play. StationChat still handles mail. Both services run as the same user and share the private ~/.swg-crs directory. Set this flag only after installing the ChatServer changes below and restarting ChatServer. Keep the relay stopped during the switch. A chat-ready file belongs to ChatServer and a ready file belongs to StationChat.

The overlay includes both modified ChatServer files. Skip the diff below if you copied them. For src revision 8279933 use `git apply --unidiff-zero` from swg-main/src if the changes are absent. Build ChatServer with the configured PostgreSQL environment and allow CentralServer to replace it. A chat_sent receipt records submission to a connected session. Verify delivery from the game client.

```diff
diff --git a/engine/server/application/ChatServer/src/shared/ChatServer.cpp b/engine/server/application/ChatServer/src/shared/ChatServer.cpp
index 578206de..8ea0223e 100755
--- a/engine/server/application/ChatServer/src/shared/ChatServer.cpp
+++ b/engine/server/application/ChatServer/src/shared/ChatServer.cpp
@@ -201,0 +202,89 @@ std::string toUpper(const std::string & source)
+#include <fstream>
+#include <codecvt>
+#include <locale>
+#include <unistd.h>
+#include <chrono>
+
+namespace {
+struct CrsSession { unsigned station; std::string name; };
+std::unordered_map<NetworkId, CrsSession, NetworkId::Hash> crsUsers;
+std::string crsDir() {
+    const char *home = std::getenv("HOME");
+    return home ? std::string(home)+"/.swg-crs/" : std::string();
+}
+void crsPoll() {
+    using Clock = std::chrono::steady_clock;
+    static auto next = Clock::now();
+    if (Clock::now()<next) return;
+    next = Clock::now()+std::chrono::milliseconds(250);
+    const auto dir=crsDir();
+    if (dir.empty() || access((dir+"chat-ready").c_str(),F_OK)!=0 ||
+        access((dir+"active").c_str(),F_OK)==0 || access((dir+"result").c_str(),F_OK)==0 ||
+        std::rename((dir+"chat-ready").c_str(),(dir+"active").c_str())!=0) return;
+    std::ifstream f(dir+"active");
+    std::string id,station,address,name,body,mode;
+    std::getline(f,id);
+    const char *status="failed";
+    try {
+        if (std::getline(f,station) && std::getline(f,address) && std::getline(f,name) &&
+            std::getline(f,body) && std::getline(f,mode) && mode=="chat" &&
+            address==std::string("SOE+SWG+")+ConfigChatServer::getClusterName() && !body.empty()) {
+            std::wstring_convert<std::codecvt_utf8_utf16<char16_t>,char16_t> utf;
+            auto wide=utf.from_bytes(body);
+            Unicode::String text(wide.begin(),wide.end());
+            const auto end=body.find(']');
+            std::string alias="CSR_Support";
+            if(body.compare(0,5,"[CSR_")==0 && end>5 && end<=65 &&
+                body.find_first_not_of("ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-",1)==end)
+                alias=body.substr(1,end-1);
+            ChatAvatarId sender("SWG",ConfigChatServer::getClusterName(),alias);
+            ChatInstantMessageToClient message(sender,text,Unicode::String());
+            status="waiting";
+            for (auto const &entry:crsUsers) {
+                if (!entry.second.station || std::to_string(entry.second.station)!=station ||
+                    !ChatServer::getConnectionForCharacter(entry.first)) continue;
+                ChatServer::sendToClient(entry.first,message);
+                status="chat_sent";
+            }
+        }
+    } catch (...) { status="failed"; }
+    std::ofstream receipt(dir+"result.tmp");
+    receipt<<id<<'\n'<<status<<'\n';
+    receipt.close();
+    if(receipt) std::rename((dir+"result.tmp").c_str(),(dir+"result").c_str());
+}
+bool crsQueue(NetworkId const &id, Unicode::String const &msg, std::string const &alias) {
+    auto user=crsUsers.find(id);
+    const auto dir=crsDir();
+    if(dir.empty() || user==crsUsers.end() || !user->second.station || msg.empty() || msg.size()>=512) return false;
+    try {
+        std::wstring_convert<std::codecvt_utf8_utf16<char16_t>,char16_t> utf;
+        auto text=utf.to_bytes(std::u16string(msg.begin(),msg.end()));
+        if(text.find_first_not_of(" \t\r\n")==std::string::npos || text.find('\0')!=std::string::npos) return false;
+        for(char &c:text) if(c=='\r'||c=='\n') c=' ';
+        auto path=dir+"incoming-XXXXXX";
+        int fd=mkstemp(&path[0]);
+        if(fd<0) return false;
+        close(fd);
+        std::ofstream out(path);
+        out<<user->second.station<<"\nSOE+SWG+"<<ConfigChatServer::getClusterName()<<'\n'<<user->second.name<<'\n'<<text<<'\n'<<alias<<'\n';
+        out.close();
+        if(out && std::rename(path.c_str(),(path+".reply").c_str())==0) return true;
+        std::remove(path.c_str());
+    } catch (...) {}
+    return false;
+}
+}
+
+bool queueSupportTell(NetworkId const &id, unsigned sequence, ChatAvatarId const &target, Unicode::String const &message)
+{
+    const auto name=toLower(target.name);
+    if ((name!="crs" && (name.compare(0,4,"csr_")!=0 || name.size()<5 || name.size()>64 ||
+        name.find_first_not_of("abcdefghijklmnopqrstuvwxyz0123456789_-")!=std::string::npos)) || toLower(target.cluster)!=toLower(ConfigChatServer::getClusterName()) ||
+        toLower(target.gameCode)!="swg") return false;
+    bool queued=crsQueue(id,message,name);
+    ChatOnSendInstantMessage ack(sequence,queued ? 0 : 1);
+    ChatServer::sendToClient(id,ack);
+    return true;
+}
+
@@ -210,0 +300 @@ uint64_t t2 = Clock::timeMs();
+	crsPoll();
@@ -1036,0 +1127 @@ void ChatServer::connectPlayer(ConnectionServerConnection * connection, const un
+	crsUsers[networkId] = {suid,toLower(characterName)};
@@ -1370,0 +1462 @@ void ChatServer::disconnectPlayer(const NetworkId & id)
+		crsUsers.erase(id);
@@ -2074 +2166,2 @@ void ChatServer::sendInstantMessage(const NetworkId & fromId, const unsigned int
-			const ChatAvatar * from = &(aed->chatAvatar);
+			if (queueSupportTell(fromId,sequence,n,message)) return;
+            const ChatAvatar * from = &(aed->chatAvatar);
diff --git a/engine/server/application/ChatServer/src/shared/ConnectionServerConnection.cpp b/engine/server/application/ChatServer/src/shared/ConnectionServerConnection.cpp
index 4eb676ec..df1a1fb1 100755
--- a/engine/server/application/ChatServer/src/shared/ConnectionServerConnection.cpp
+++ b/engine/server/application/ChatServer/src/shared/ConnectionServerConnection.cpp
@@ -160 +160,3 @@ void ConnectionServerConnection::onReceive(const Archive::ByteStream & message)
-					ChatAvatarId fromName;
+					extern bool queueSupportTell(NetworkId const &, unsigned, ChatAvatarId const &, Unicode::String const &);
+                    if (queueSupportTell(*i,chat.getSequence(),characterName,chat.getMessage())) return;
+                    ChatAvatarId fromName;
```
