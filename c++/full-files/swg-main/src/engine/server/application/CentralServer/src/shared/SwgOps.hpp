#pragma once
#include <cstdio>
#include <cstdlib>
#include <ctime>
#include <fstream>
#include <string>

// Only accept locally staged, short-lived requests. No console text comes from WordPress.
namespace SwgOps {
template<class Alert, class Stop, class Start, class Drain>
void tick(Alert alert, Stop stop, Start start, Drain drain)
{
    static char const* const directory = std::getenv("SWG_OPS_DIR");
    if (!directory || !*directory) return;
    static std::time_t last = 0;
    static std::time_t until = 0;
    static std::string pending;
    std::time_t const now = std::time(nullptr);
    if (now == last) return;
    last = now;
    std::string const root = std::string(directory) + "/";
    if (now % 5 == 0) {
        std::ofstream pulse(root + "pulse");
        pulse << now;
        std::ofstream capability(root + "warning-v2");
        capability << now;
    }
    if (!pending.empty()) {
        if (now > until || start(pending)) pending.clear();
    }
    std::string const active = root + "inflight";
    if (std::ifstream(active) || std::ifstream(root + "receipt")) return;
    if (std::rename((root + "request").c_str(), active.c_str()) != 0) return;
    std::ifstream input(active);
    std::string id, action, name, scene;
    long long expiry = 0;
    bool ok = false;
    if (input >> id >> expiry >> action >> name >> scene && expiry >= now && expiry <= now + 20 &&
        name.size() <= 64 && scene.size() <= 128 &&
        name.find_first_not_of("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_") == std::string::npos &&
        scene.find_first_not_of("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-") == std::string::npos) {
        if ((action == "warn10" || action == "warn15" || action == "warn30") && name == "CentralServer" && scene == "-") {
            ok = alert("Galaxy restart in " + action.substr(4) + " minutes. Please log out safely.");
        } else if (action == "warn") {
            std::string const message = name == "CentralServer" ? "restart 5 min all servers" :
                scene != "-" ? "Restart this planet 5 mins" : "Restart " + name + " in 5 mins";
            ok = alert(message);
        } else if (action == "drain" && name == "CentralServer" && scene == "-") {
            ok = drain();
        } else if (action == "planet" && name == "PlanetServer" && scene != "-" && pending.empty() && stop(scene)) {
            pending = scene;
            until = now + 180;
            ok = true;
        }
    }
    input.close();
    std::ofstream result(root + "receipt.tmp");
    result << id << ' ' << (ok ? "ok" : "failed") << ' ' << now << '\n';
    result.close();
    if (result) std::rename((root + "receipt.tmp").c_str(), (root + "receipt").c_str());
}
}
