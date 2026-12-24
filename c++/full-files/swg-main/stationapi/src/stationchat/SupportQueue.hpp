#pragma once

#include "PersistentMessage.hpp"
#include <chrono>
#include <codecvt>
#include <cstdio>
#include <cstdlib>
#include <ctime>
#include <fstream>
#include <locale>
#include <string>
#include <unistd.h>
#include <vector>
#include <algorithm>

namespace support {
struct Job {
    uint32_t station;
    std::u16string address, name, text;
    bool reminder = false;
};

inline bool isSupportName(std::u16string name) {
    for (auto& c : name) if (c >= u'A' && c <= u'Z') c += u'a' - u'A';
    return name == u"crs" || (name.size() >= 5 && name.size() <= 64 && name.compare(0,4,u"csr_")==0 &&
        name.find_first_not_of(u"abcdefghijklmnopqrstuvwxyz0123456789_-")==std::u16string::npos);
}

// Only the authenticated gateway avatar supplies the station and galaxy.
template<class Avatar>
bool reply(Avatar* sender, const std::u16string& address, const std::u16string& body, const std::u16string& alias = u"CRS") {
    const char* dir = std::getenv("SWG_CRS_DIR");
    if (!isSupportName(alias) || !dir || !*dir || !sender || !sender->IsOnline() || !sender->GetUserId() ||
        address != sender->GetAddress() || body.empty() || body.size() > 512) return false;
    try {
        std::wstring_convert<std::codecvt_utf8_utf16<char16_t>, char16_t> utf;
        auto text = utf.to_bytes(body);
        if (text.find_first_not_of(" \t\r\n") == std::string::npos || text.find('\0') != std::string::npos) return false;
        std::replace(text.begin(),text.end(),'\n',' ');
        std::replace(text.begin(),text.end(),'\r',' ');
        std::string path = std::string(dir) + "/incoming-XXXXXX";
        int fd = mkstemp(&path[0]);
        if (fd < 0) return false;
        close(fd);
        std::ofstream file(path);
        file << sender->GetUserId() << '\n' << utf.to_bytes(address) << '\n'
             << utf.to_bytes(sender->GetName()) << '\n' << text << '\n' << utf.to_bytes(alias) << '\n';
        file.close();
        if (file && std::rename(path.c_str(), (path+".reply").c_str()) == 0) return true;
        std::remove(path.c_str());
    } catch (...) {}
    return false;
}

// Run on the gateway thread, where the online avatar cache is maintained.
template<class Avatars, class Mail, class Client>
const char* deliver(const Job& job, Avatars& avatars, Mail& mail, Client& client) {
    auto* system = avatars.GetAvatar(u"SYSTEM", job.address);
    if (!system || !system->IsOnline())
        return "unavailable";
    if (!job.station) return "no_avatar";
    if (!job.reminder) {
        bool sent = false;
        for (auto* avatar : avatars.GetOnlineAvatars()) {
            if (!avatar || avatar == system || !avatar->IsOnline() || avatar->GetAddress() != job.address ||
                avatar->GetUserId() != job.station || avatar->IsIgnored(system)) continue;
            client.SendInstantMessageUpdate(system, avatar, job.text, u"");
            sent = true;
        }
        return sent ? "chat_sent" : "waiting";
    }
    auto* target = avatars.GetAvatar(job.name, job.address);
    if (!target || target->GetUserId() != job.station || target == system) return "no_avatar";
    if (target->IsIgnored(system)) return "ignored";
    PersistentMessage message{};
    message.header.avatarId = target->GetAvatarId();
    message.header.sentTime = static_cast<uint32_t>(std::time(nullptr));
    const auto end = job.text.find(u']');
    auto alias = job.text.substr(1,end-1);
    message.header.fromName = end != std::u16string::npos && isSupportName(alias) ? alias : u"CSR_Support";
    message.header.fromAddress = target->GetAddress();
    message.header.subject = u"Support ticket reminder";
    message.message = job.text;
    mail.StoreMessage(message);
    return "offline_mail";
}

// One local relay and one gateway per private spool. Never replay a claimed job.
template<class Dispatch>
void poll(Dispatch dispatch) {
    static const char* dir = std::getenv("SWG_CRS_DIR");
    if (!dir || !*dir) return;
    using Clock = std::chrono::steady_clock;
    static auto next = Clock::now();
    if (Clock::now() < next) return;
    next = Clock::now() + std::chrono::milliseconds(500);
    const std::string base = std::string(dir) + "/";
    const auto active = base + "active";
    if (std::ifstream(active) || std::ifstream(base + "result")) return;
    if (std::rename((base + "ready").c_str(), active.c_str()) != 0) return;

    std::ifstream input(active);
    std::string id, station, address, name, body, mode;
    std::getline(input, id);
    const char* status = "failed";
    try {
        if (std::getline(input, station) && std::getline(input, address) &&
            std::getline(input, name) && std::getline(input, body) &&
            !name.empty() && !body.empty() && body.size() <= 420 &&
            station.find_first_not_of("0123456789") == std::string::npos) {
            std::getline(input, mode);
            const auto uid = std::stoull(station);
            std::wstring_convert<std::codecvt_utf8_utf16<char16_t>, char16_t> utf;
            if (uid && uid <= UINT32_MAX)
                status = dispatch(Job{static_cast<uint32_t>(uid), utf.from_bytes(address),
                                      utf.from_bytes(name), utf.from_bytes(body), mode == "reminder"});
        }
    } catch (...) {
        // StationAPI also throws SQLite3Exception, which is not a std::exception.
        status = "failed";
    }
    input.close();
    std::ofstream result(base + "result.tmp");
    result << id << '\n' << status << '\n';
    result.close();
    if (result) std::rename((base + "result.tmp").c_str(), (base + "result").c_str());
}
} // namespace support
