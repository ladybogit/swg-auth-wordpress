// Run only in a new, empty test directory, without a live SWG_OPS_DIR.
#include "centralserver/SwgOps.hpp"
#include <cassert>
#include <iostream>
#include <thread>
#include <chrono>

int main() {
    if (std::getenv("SWG_OPS_DIR")) return 2;
#ifdef _WIN32
    _putenv_s("SWG_OPS_DIR", ".");
#else
    setenv("SWG_OPS_DIR", ".", 1);
#endif
    std::string warning, stopped, started;
    bool draining = false;
    auto poll = [&]() {
        SwgOps::tick([&](std::string s){warning=s;return true;},
            [&](std::string s){stopped=s;return true;},
            [&](std::string s){started=s;return true;},
            [&](){draining=true;return true;});
    };
    auto run = [&](std::string request, int age=10) {
        std::ofstream("request") << "test " << std::time(nullptr)+age << ' ' << request << '\n';
        poll();
        std::ifstream receipt("receipt");
        std::string id, status;
        receipt >> id >> status;
        assert(id=="test");
        receipt.close();
        std::remove("receipt");
        std::remove("inflight");
        std::this_thread::sleep_for(std::chrono::milliseconds(1050));
        return status;
    };
    assert(run("warn PlanetServer naboo")=="ok" && warning=="Restart this planet 5 mins");
    assert(run("warn CentralServer -")=="ok" && warning=="restart 5 min all servers");
    assert(run("warn15 CentralServer -")=="ok" && warning.find("15 minutes")!=std::string::npos);
    assert(run("warn10 LoginServer -")=="failed");
    assert(run("warn LoginServer -")=="ok" && warning=="Restart LoginServer in 5 mins");
    assert(run("planet PlanetServer naboo")=="ok" && stopped=="naboo");
    assert(run("drain CentralServer -",-10)=="failed" && !draining && started=="naboo");
    assert(run("drain CentralServer -")=="ok" && draining);
    std::cout << "CentralServer hook checks passed\n";
}
