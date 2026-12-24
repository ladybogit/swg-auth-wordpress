#include "../src/stationchat/SupportQueue.hpp"
#include <cassert>
#include <iostream>

struct Avatar {
    uint32_t station;
    bool online, ignored;
    bool IsOnline() const { return online; }
    bool IsIgnored(Avatar*) const { return ignored; }
    uint32_t GetUserId() const { return station; }
    std::u16string GetName() const { return u"pilot"; }
    uint32_t GetAvatarId() const { return 45; }
    std::u16string GetAddress() const { return u"SOE+SWG+Test"; }
};

struct Service {
    Avatar system{10,true,false}, target{42,true,false};
    Avatar alt{42,false,false}, stranger{43,true,false};
    std::vector<Avatar*> GetOnlineAvatars() { return {&system,&target,&alt,&stranger}; }
    int sent = 0, stored = 0;
    Avatar* GetAvatar(const std::u16string& name, const std::u16string& address) {
        if (address != system.GetAddress()) return nullptr;
        return name == u"SYSTEM" ? &system : name == u"pilot" ? &target : nullptr;
    }
    void SendInstantMessageUpdate(Avatar* src, Avatar* dest, const std::u16string& text, const std::u16string&) {
        assert(src == &system && (dest == &target || dest == &alt) && text == u"[CSR_Pilot] Hello");
        ++sent;
    }
    void StoreMessage(PersistentMessage& m) {
        assert(m.header.avatarId == 45 && m.header.fromName == u"CSR_Pilot");
        assert(m.header.subject == u"Support ticket reminder");
        assert(m.message == u"[CSR_Pilot] Hello");
        ++stored;
    }
};

int main(int argc, char**) {
    assert(support::isSupportName(u"CSR_Pilot"));
    assert(support::isSupportName(u"Csr_pilot"));
    assert(support::isSupportName(u"crs"));
    assert(!support::isSupportName(u"crs_player"));
    Service service;
    if (argc == 3) {
        assert(!support::reply(&service.target, service.target.GetAddress(), u"   "));
        assert(support::reply(&service.target, service.target.GetAddress(), u"Testing reply", u"CSR_Pilot"));
        return 0;
    }
    if (argc == 2) {
        support::poll([&](const support::Job& request) {
            return support::deliver(request, service, service, service);
        });
        assert(service.sent == 1);
        return 0;
    }
    support::Job job{42,u"SOE+SWG+Test",u"pilot",u"[CSR_Pilot] Hello"};
    auto send = [&](){return std::string(support::deliver(job, service, service, service));};
    assert(send() == "chat_sent" && service.sent == 1 && !service.stored);
    service.target.online = false;
    assert(send() == "waiting" && !service.stored);
    service.alt.online = true;
    assert(send() == "chat_sent" && service.sent == 2 && !service.stored);
    assert(!support::reply(&service.alt, u"wrong", u"#1 hi"));
    job.reminder = true;

    assert(send() == "offline_mail" && service.stored == 1);
    service.target.ignored = true;
    assert(send() == "ignored");
    job.station = 44;
    assert(send() == "no_avatar");
    job.name = u"missing";
    assert(send() == "no_avatar");
    service.system.online = false;
    assert(send() == "unavailable");
    assert(service.sent == 2 && service.stored == 1);
    std::cout << "StationChat delivery checks passed\n";
}
