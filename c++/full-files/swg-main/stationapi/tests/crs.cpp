#include "../src/stationchat/SupportQueue.hpp"
#include <cassert>
#include <iostream>

struct Avatar {
    uint32_t station;
    bool online, ignored;
    bool IsOnline() const { return online; }
    bool IsIgnored(Avatar*) const { return ignored; }
    uint32_t GetUserId() const { return station; }
    uint32_t GetAvatarId() const { return 45; }
    std::u16string GetAddress() const { return u"SOE+SWG+Test"; }
};

struct Service {
    Avatar system{10,true,false}, target{42,true,false};
    int sent = 0, stored = 0;
    Avatar* GetAvatar(const std::u16string& name, const std::u16string& address) {
        if (address != system.GetAddress()) return nullptr;
        return name == u"SYSTEM" ? &system : name == u"pilot" ? &target : nullptr;
    }
    void SendInstantMessageUpdate(Avatar* src, Avatar* dest, const std::u16string& text, const std::u16string&) {
        assert(src == &system && dest == &target && text == u"[CRS #1] Hello");
        ++sent;
    }
    void StoreMessage(PersistentMessage& m) {
        assert(m.header.avatarId == 45 && m.header.fromName == u"CRS");
        assert(m.header.subject == u"CRS tick upadate");
        assert(m.message == u"CRS have tryed contacting you but you were off line please update your ticket when your read");
        ++stored;
    }
};

int main(int argc, char**) {
    Service service;
    if (argc == 2) {
        support::poll([&](const support::Job& request) {
            return support::deliver(request, service, service, service);
        });
        assert(service.sent == 1);
        return 0;
    }
    support::Job job{42,u"SOE+SWG+Test",u"pilot",u"[CRS #1] Hello"};
    auto send = [&](){return std::string(support::deliver(job, service, service, service));};
    assert(send() == "chat_sent" && service.sent == 1 && !service.stored);
    service.target.online = false;
    assert(send() == "offline_mail" && service.stored == 1);
    service.target.ignored = true;
    assert(send() == "ignored");
    job.station = 43;
    assert(send() == "no_avatar");
    job.name = u"missing";
    assert(send() == "no_avatar");
    service.system.online = false;
    assert(send() == "unavailable");
    assert(service.sent == 1 && service.stored == 1);
    std::cout << "StationChat delivery checks passed\n";
}
