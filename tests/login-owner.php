<?php
// Generate a standalone C++ test from the production login and cleanup paths.
// php tests/login-owner.php > /tmp/login-owner.cpp && c++ -std=c++14 /tmp/login-owner.cpp -o /tmp/login-owner && /tmp/login-owner
if (PHP_SAPI !== 'cli') exit;
$root=__DIR__.'/../c++/full-files/swg-main/src/engine/server/application/LoginServer/src/shared/';
$server=file_get_contents($root.'LoginServer.cpp');
$client=file_get_contents($root.'ClientConnection.cpp');
function fragment($source,$from,$to) {
    $start=strpos($source,$from);
    $end=strpos($source,$to,$start);
    if ($start===false || $end===false) throw new RuntimeException('Missing fragment '.$from);
    return substr($source,$start,$end-$start);
}
$pre=fragment($server,'LoginServer::onValidateClient(StationId','// encrypt the clients credentials');
$remove=fragment($server,'void LoginServer::removeClient(int','void LoginServer::installSessionValidation');
$packet=fragment($client,'// A repeated login packet','// send the client the server "now"');
echo <<<'CPP'
#include <cassert>
#include <map>
#include <string>
#include <utility>
#define LOG(tag,text) ((void)0)
#define IGNORE_RETURN(x) ((void)(x))
#define NOT_NULL(x) assert(x)
#define UNREF(x) ((void)(x))
using StationId=unsigned int;
using uint32=unsigned int;
struct ErrorMessage { ErrorMessage(const char*,const char*){} };
struct AdminAccountManager { static int getAdminLevel(const std::string&) {return 0;} };
struct ClientConnection {
    bool validated=false;
    StationId station=0;
    int errors=0, issued=0, requests=0;
    bool getIsValidated() const {return validated;}
    void setIsValidated(bool flag) {validated=flag;}
    void setIsSecure(bool){}
    void setAdminLevel(int){}
    void setStationId(StationId id){station=id;}
    StationId getStationId() const {return station;}
    void send(ErrorMessage&,bool){++errors;}
    void packet() {
CPP;
echo "\n",$packet,"\n++requests; }\n};\n";
echo <<<'CPP'
struct LoginServer {
    std::map<int,ClientConnection*> m_clientMap;
    std::map<StationId,ClientConnection*> m_validatedClientMap;
    void removeClient(int);
    void onValidateClient(StationId,const std::string&,ClientConnection*,bool=true,const char* =nullptr,uint32=0,uint32=0);
};
CPP;
echo "\n",$remove,"\nvoid ",$pre,"\nUNREF(sessionKey); ++conn->issued;\n}\n";
echo <<<'CPP'
int main() {
    LoginServer server;
    ClientConnection first,second,late;
    StationId const id=429800699u;
    server.m_clientMap={{1,&first},{2,&second},{3,&late}};
    first.packet();
    server.onValidateClient(id,"player",&first);
    first.packet();
    server.onValidateClient(id,"player",&first);
    assert(first.requests==1 && first.issued==1 && first.errors==0);
    server.onValidateClient(id,"player",&second);
    assert(second.errors==1 && !second.validated && second.issued==0);
    server.removeClient(2);
    assert(server.m_validatedClientMap.at(id)==&first);
    late.setStationId(id);
    late.setIsValidated(true);
    server.removeClient(3);
    assert(server.m_validatedClientMap.at(id)==&first);
    server.removeClient(1);
    assert(server.m_validatedClientMap.empty());
    server.m_clientMap[4]=&second;
    server.onValidateClient(id,"player",&second);
    assert(second.issued==1 && server.m_validatedClientMap.at(id)==&second);
    server.removeClient(4);
    assert(server.m_validatedClientMap.empty() && server.m_clientMap.empty());
}
CPP;
